<?php

namespace Phaseolies\Database\Entity;

use PDOException;
use PDO;
use Phaseolies\Database\Entity\Query\{
    BaseBuilder,
    Debuggable,
    QueryUtils,
    InteractsWithBigDataProcessing,
    InteractsWithModelQueryProcessing,
    CollectsRelations,
    InteractsWithNestedRelations,
    InteractsWithSoftDeleteScope
};
use Phaseolies\Support\Contracts\Encryptable;
use Phaseolies\Support\Collection;
use Phaseolies\Database\Entity\Model;

class Builder extends BaseBuilder
{
    /**
     * How many parent keys one relation query may carry
     */
    private const PARENT_KEYS_PER_QUERY = 5000;

    /**
     * How many parent keys one UNION reads on servers without window functions
     *
     * @var int
     */
    private const PARENT_KEYS_PER_UNION = 100;

    use InteractsWithModelQueryProcessing;
    use InteractsWithBigDataProcessing;
    use QueryUtils;
    use Debuggable;
    use CollectsRelations;
    use InteractsWithNestedRelations;
    use InteractsWithSoftDeleteScope {
        InteractsWithSoftDeleteScope::buildWhereClause as protected buildSoftDeleteWhereClause;
    }

    /**
     * The class name of the model associated with this query.
     *
     * @var string
     */
    protected string $modelClass;

    /**
     * The number of rows to display per page for pagination.
     *
     * @var int
     */
    protected int $rowPerPage;

    /**
     * Holds the relationships to be eager loaded
     *
     * @var array
     */
    protected array $eagerLoad = [];

    /**
     * @var array
     */
    protected array $relationInfo = [];

    /**
     * @var bool
     */
    protected bool $takeWithoutEncryption = true;

    /**
     * @var bool
     */
    protected bool $withoutHooks = false;

    /**
     * @var bool
     */
    protected bool $withHooks = false;

    /**
     * The condition that ties this query to the model it was reached from
     *
     * @var array{0: string, 1: array}|null
     */
    protected ?array $relationScope = null;

    /**
     * @var bool
     */
    protected bool $suppressEagerLoad = false;

    /**
     * The resolved connection name for this builder.
     *
     * @var string|null
     */
    protected ?string $connectionName = null;

    /**
     * @param PDO $pdo
     * @param string $table
     * @param string $modelClass
     * @param int $rowPerPage
     * @param string|null $connectionName
     */
    public function __construct(PDO $pdo, string $table, string $modelClass, int $rowPerPage, ?string $connectionName = null)
    {
        $this->pdo = $pdo;
        $this->table = $table;
        $this->modelClass = $modelClass;
        $this->rowPerPage = $rowPerPage;
        $this->connectionName = $connectionName;
    }

    /**
     * Combine the query's conditions with the relation scope, if there is one
     *
     * @return array [sql, bindings]
     */
    protected function buildWhereClause(): array
    {
        [$sql, $bindings] = $this->buildSoftDeleteWhereClause();

        if ($this->relationScope === null) {
            return [$sql, $bindings];
        }

        [$scopeSql, $scopeBindings] = $this->relationScope;

        return [
            $sql === '' ? $scopeSql : "({$sql}) AND {$scopeSql}",
            array_merge($bindings, $scopeBindings),
        ];
    }

    /**
     * Limit this query to rows whose column equals the value.
     *
     * @param string $column
     * @param mixed $value
     * @return static
     */
    public function constrainToColumn(string $column, mixed $value): static
    {
        if ($value === null) {
            return $this->constrainToNothing();
        }

        $this->relationScope = [
            $this->quoteIdentifier($this->tableReference() . '.' . $column) . ' = ?',
            [$value],
        ];

        return $this;
    }

    /**
     * Limit this query to rows that the pivot table links to the parent
     *
     * @param string $pivotTable
     * @param string $foreignKey
     * @param string $relatedKey
     * @param string $ownerKey
     * @param mixed $parentKey
     * @return static
     */
    public function constrainToPivot(
        string $pivotTable,
        string $foreignKey,
        string $relatedKey,
        string $ownerKey,
        mixed $parentKey
    ): static {
        if ($parentKey === null) {
            return $this->constrainToNothing();
        }

        $quote = fn(string $identifier) => $this->quoteIdentifier($identifier);

        $this->relationScope = [
            $quote($this->tableReference() . '.' . $ownerKey)
                . ' IN (SELECT ' . $quote($pivotTable . '.' . $relatedKey)
                . ' FROM ' . $quote($pivotTable)
                . ' WHERE ' . $quote($pivotTable . '.' . $foreignKey) . ' = ?)',
            [$parentKey],
        ];

        return $this;
    }

    /**
     * Limit this query to rows that will never match
     *
     * @return static
     */
    private function constrainToNothing(): static
    {
        $this->relationScope = ['1 = 0', []];

        return $this;
    }

    /**
     * Skip model hooks for the next write on every model this builder
     * creates or loads.
     *
     * @return self
     */
    public function withoutHook(): self
    {
        $this->withoutHooks = true;

        return $this;
    }

    /**
     * Run model hooks for update(), delete(), restore() and forceDelete()
     * by writing each matching model on its own.
     *
     * @return self
     */
    public function withHooks(): self
    {
        $this->withHooks = true;

        return $this;
    }

    /**
     * Run the callback on each matching model, in chunks by primary key.
     * Returns false if any callback returned false.
     *
     * @param \Closure(Model): bool $callback
     * @return bool
     */
    private function eachModelWithHooks(\Closure $callback): bool
    {
        $this->assertWithoutHaving('update or delete rows');
        $this->assertWithoutUnion('update or delete rows');

        $ok = true;

        $run = function ($models) use ($callback, &$ok) {
            foreach ($models as $model) {
                if ($callback($model) === false) {
                    $ok = false;
                }
            }
        };

        if ($this->limit === null && $this->offset === null && $this->joins === []) {
            $this->chunkById(500, $run);

            return $ok;
        }

        foreach (array_chunk($this->matchedKeys(), 500) as $keys) {
            $query = $this->getModel()->newQuery()->withoutSoftDeleteScope();
            $query->withoutHooks = $this->withoutHooks;

            $run($query->whereIn($this->getModel()->getKeyName(), $keys)->get());
        }

        return $ok;
    }

    /**
     * Get the primary keys of the rows this query matches
     *
     * @return array
     */
    private function matchedKeys(): array
    {
        $query = $this->withoutEagerLoad();
        $query->fields = ["{$this->tableReference()}.{$this->getModel()->getKeyName()} as doppar_key"];

        return array_values(array_unique(array_column(iterator_to_array($query->fetchRows(), false), 'doppar_key')));
    }

    /**
     * Update the first model matching the attributes, or create it.
     *
     * @param array $attributes
     * @param array $values
     * @return Model
     */
    public function updateOrCreate(array $attributes, array $values = []): Model
    {
        $model = $this->firstMatching($attributes);

        if ($model) {
            $model->fill($values);
            $model->save();

            return $model;
        }

        return $this->create(array_merge($attributes, $values));
    }

    /**
     * Retrieve the first model matching the attributes, or create it.
     *
     * @param array $attributes
     * @param array $values
     * @return Model
     */
    public function firstOrCreate(array $attributes, array $values = []): Model
    {
        return $this->firstMatching($attributes)
            ?? $this->create(array_merge($attributes, $values));
    }

    /**
     * @param array $attributes
     * @return Model|null
     */
    private function firstMatching(array $attributes): ?Model
    {
        $query = (clone $this)->groupConditions();

        foreach ($attributes as $field => $value) {
            $query->where($field, $value);
        }

        return $query->first();
    }

    /**
     * Create a new model instance and save it to the database
     *
     * @param array $attributes
     * @return Model
     */
    public function create(array $attributes): Model
    {
        $modelClass = $this->modelClass;
        $model = new $modelClass();

        if ($this->withoutHooks) {
            $model->withoutHook();
        }

        if ($this->connectionName !== null) {
            $model->setConnectionName($this->connectionName);
        }

        $model->fill($attributes);
        $model->save();

        return $model;
    }

    /**
     * Set the relationship info
     *
     * @param array $info
     * @return self
     */
    public function setRelationInfo(array $info): self
    {
        $this->relationInfo = $info;

        return $this;
    }

    /**
     * Indicates that data should be fetched without encryption.
     *
     * @return self
     */
    public function withoutEncryption(): self
    {
        $this->takeWithoutEncryption = false;

        return $this;
    }

    /**
     * Filter records that have at least one related record in the given relationship
     *
     * @param string $relation
     * @param callable|null $callback
     * @return self
     */
    public function present(string $relation, ?callable $callback = null): self
    {
        return $this->handleRelationshipExists($relation, $callback, 'AND', 'EXISTS');
    }

    /**
     * Filter records that have at least one related record in the given relationship
     * using OR condition with previous where clauses
     *
     * @param string $relation
     * @param callable|null $callback
     * @return self
     */
    public function orPresent(string $relation, ?callable $callback = null): self
    {
        return $this->handleRelationshipExists($relation, $callback, 'OR', 'EXISTS');
    }

    /**
     * Filter records that don't have any related records in the given relationship
     *
     * @param string $relation
     * @param callable|null $callback
     * @return self
     */
    public function absent(string $relation, ?callable $callback = null): self
    {
        return $this->handleRelationshipExists($relation, $callback, 'AND', 'NOT EXISTS');
    }

    /**
     * Filter records that don't have any related records in the given relationship
     * using OR condition with previous where clauses
     *
     * @param string $relation
     * @param callable|null $callback
     * @return self
     */
    public function orAbsent(string $relation, ?callable $callback = null): self
    {
        return $this->handleRelationshipExists($relation, $callback, 'OR', 'NOT EXISTS');
    }

    /**
     * Internal method to handle both present and orPresent functionality
     *
     * @param string $relation
     * @param callable|null $callback
     * @param string $boolean AND/OR
     * @param string $type EXISTS/NOT EXISTS
     * @return self
     */
    private function handleRelationshipExists(string $relation, ?callable $callback, string $boolean = 'AND', string $type = 'EXISTS'): self
    {
        if (str_contains($relation, '.')) {
            return $this->handleNestedRelationshipExists($relation, $callback, $boolean, $type);
        }

        $model = $this->getModel();

        return $this->addRelationCondition($boolean, $type, static function (self $query, string $parent) use ($model, $relation, $callback): array {
            $relatedQuery = $query->subqueryFor($model, $relation, $callback);
            $bindings = [];

            $subquery = $model->getLastRelationType() === 'bindToMany'
                ? $query->buildManyToManySubquery($model, $relatedQuery, $callback !== null, $parent, $bindings)
                : $query->buildDirectRelationshipSubquery($model, $relatedQuery, $parent, $bindings);

            return [$subquery, $bindings];
        });
    }

    /**
     * Add a condition on a relation, which can be built again when its parent table gets another name
     *
     * @param string $boolean
     * @param string $type
     * @param \Closure(self, string): array{0: string, 1: array} $build
     * @return self
     */
    private function addRelationCondition(string $boolean, string $type, \Closure $build): self
    {
        $parent = $this->tableReference();
        [$subquery, $bindings] = $build($this, $parent);

        $this->conditions[] = [
            'type' => $type,
            'subquery' => "{$subquery} LIMIT 1",
            'bindings' => $bindings,
            'boolean' => $boolean,
            'parent' => $parent,
            'build' => $build,
        ];

        return $this;
    }

    /**
     * Build subquery for many-to-many relationships
     *
     * @param Model $model
     * @param self $relatedQuery
     * @param bool $constrained
     * @param string $parent
     * @param array $bindings
     * @return string
     */
    private function buildManyToManySubquery(Model $model, self $relatedQuery, bool $constrained, string $parent, array &$bindings): string
    {
        $pivotTable = $model->getLastPivotTable();
        $foreignKey = $model->getLastForeignKey();
        $relatedKey = $model->getLastRelatedKey();
        $relatedTable = $relatedQuery->table;
        $relatedPrimaryKey = $relatedQuery->getModel()->getKeyName();

        $quote = fn($identifier) => $this->quoteIdentifier($identifier);

        $usedNames = [$parent];
        [$pivotSql, $pivot] = $this->subqueryTable($pivotTable, $usedNames);
        [$relatedSql, $related] = $this->subqueryTable($relatedTable, $usedNames);

        $softDeleteConstraint = $relatedQuery->compileSoftDeleteConstraint($related);

        $subquery = "SELECT 1 FROM {$pivotSql}";

        if ($constrained || $softDeleteConstraint !== null || $relatedQuery->conditions !== [] || $relatedQuery->joins !== []) {
            $subquery .= " INNER JOIN {$relatedSql} ON {$quote($pivot)}.{$quote($relatedKey)} = {$quote($related)}.{$quote($relatedPrimaryKey)}"
                . $relatedQuery->compileJoins();
            array_push($bindings, ...$relatedQuery->getJoinBindings());
        }

        $subquery .= " WHERE {$quote($pivot)}.{$quote($foreignKey)} = {$quote($parent)}.{$quote($model->getKeyName())}";

        $subquery .= $this->compileRelatedConditions($relatedQuery, [$relatedTable => $related, $pivotTable => $pivot], $related, $bindings);

        if ($softDeleteConstraint !== null) {
            $subquery .= " AND {$softDeleteConstraint}";
        }

        return $this->filterRelatedGroups($subquery, $relatedQuery, "{$quote($pivot)}.{$quote($foreignKey)}", $bindings);
    }

    /**
     * Build subquery for one-to-one and one-to-many relationships
     *
     * @param Model $model
     * @param self $relatedQuery
     * @param string $parent
     * @param array $bindings
     * @return string
     */
    private function buildDirectRelationshipSubquery(Model $model, self $relatedQuery, string $parent, array &$bindings): string
    {
        $foreignKey = $model->getLastForeignKey();
        $localKey = $model->getLastLocalKey();
        $relatedTable = $relatedQuery->table;

        $quote = fn($identifier) => $this->quoteIdentifier($identifier);

        $usedNames = [$parent];
        [$relatedSql, $related] = $this->subqueryTable($relatedTable, $usedNames);

        $subquery = "SELECT 1 FROM {$relatedSql}{$relatedQuery->compileJoins()}"
            . " WHERE {$quote($related)}.{$quote($foreignKey)} = {$quote($parent)}.{$quote($localKey)}";
        array_push($bindings, ...$relatedQuery->getJoinBindings());

        $subquery .= $this->compileRelatedConditions($relatedQuery, [$relatedTable => $related], $related, $bindings);

        if (($softDeleteConstraint = $relatedQuery->compileSoftDeleteConstraint($related)) !== null) {
            $subquery .= " AND {$softDeleteConstraint}";
        }

        return $this->filterRelatedGroups($subquery, $relatedQuery, "{$quote($related)}.{$quote($foreignKey)}", $bindings);
    }

    /**
     * Add the HAVING clause of a related query to its subquery, grouping by the parent when it has no grouping
     *
     * @param string $subquery
     * @param self $relatedQuery
     * @param string $parentColumn
     * @param array $bindings
     * @return string
     */
    private function filterRelatedGroups(string $subquery, self $relatedQuery, string $parentColumn, array &$bindings): string
    {
        if ($relatedQuery->having === []) {
            return $subquery;
        }

        if ($relatedQuery->groupBy === []) {
            $relatedQuery->groupBy = [$parentColumn];
        }

        $select = clone $relatedQuery;
        $select->fields = $relatedQuery->fieldsBehindGroupedAliases();

        array_push($bindings, ...$relatedQuery->getGroupBindings(), ...$relatedQuery->getHavingBindings());

        return 'SELECT ' . (implode(', ', $select->compileGroupedFields()) ?: '1')
            . substr($subquery, strlen('SELECT 1'))
            . ' GROUP BY ' . implode(', ', $relatedQuery->wrapColumns($relatedQuery->groupBy))
            . $relatedQuery->compileHaving();
    }

    /**
     * Name a table for a hand-built subquery, aliasing it when the outer
     * query or an earlier join already uses that name.
     *
     * @param string $table
     * @param array<int, string> $usedNames
     * @return array{0: string, 1: string} [FROM/JOIN fragment, name to reference it by]
     */
    private function subqueryTable(string $table, array &$usedNames): array
    {
        if (!in_array($table, $usedNames, true)) {
            $usedNames[] = $table;

            return [$this->quoteIdentifier($table), $table];
        }

        $suffix = 1;

        do {
            $alias = "{$table}_sub{$suffix}";
            $suffix++;
        } while (in_array($alias, $usedNames, true));

        $usedNames[] = $alias;

        return ["{$this->quoteIdentifier($table)} AS {$this->quoteIdentifier($alias)}", $alias];
    }

    /**
     * Get the query of a relation to build a subquery from, with the user's callback applied
     *
     * @param Model $model
     * @param string $relation
     * @param callable|null $callback
     * @return self
     */
    private function subqueryFor(Model $model, string $relation, ?callable $callback = null): self
    {
        $query = $this->relationQuery($model, $relation);
        $query->pdo = $this->pdo;
        $query->connectionName = $this->connectionName;

        $this->constrainRelated($query, $callback);

        return $query;
    }

    /**
     * Compile the conditions of a related query into an " AND (...)" fragment
     * for a hand-built subquery.
     *
     * @param self $relatedQuery
     * @param array<string, string> $references
     * @param string $related
     * @param array $bindings
     * @return string
     */
    private function compileRelatedConditions(self $relatedQuery, array $references, string $related, array &$bindings): string
    {
        $this->qualifyColumns($relatedQuery, $references, $related);

        [$whereSql, $whereBindings] = $relatedQuery->buildConditionWhereClause();

        if ($whereSql === '') {
            return '';
        }

        $bindings = array_merge($bindings, $whereBindings);

        return " AND ({$whereSql})";
    }

    /**
     * Qualify the column names of a query, including those of nested groups,
     * with the names that its tables are referred to by.
     *
     * @param BaseBuilder $query
     * @param array<string, string> $references
     * @param string $default
     * @param array<int, string>|null $only
     * @return void
     */
    private function qualifyColumns(BaseBuilder $query, array $references, string $default, ?array $only = null): void
    {
        $qualify = function (string $column) use ($references, $default, $only): string {
            if (preg_match('/^[A-Za-z_]\w*$/', $column)) {
                return $only === null || in_array($column, $only, true) ? "{$default}.{$column}" : $column;
            }

            if (preg_match('/^([A-Za-z_]\w*)\.([A-Za-z_]\w*)$/', $column, $parts)) {
                return ($references[$parts[1]] ?? $parts[1]) . '.' . $parts[2];
            }

            return $column;
        };

        foreach ($query->conditions as &$condition) {
            $type = $condition['type'] ?? null;

            if ($type === 'NESTED') {
                $condition['query'] = clone $condition['query'];
                $this->qualifyColumns($condition['query'], $references, $default, $only);
            } elseif ($type === 'COLUMN') {
                $condition['first'] = $qualify($condition['first']);
                $condition['second'] = $qualify($condition['second']);
            } elseif (isset($condition['build'])) {
                $condition = $this->renameParent($condition, $references);
            } elseif (isset($condition['query'])) {
                $condition['query'] = $this->renameOuterTables($condition['query'], $references);

                if (isset($condition['column'])) {
                    $condition['column'] = $qualify($condition['column']);
                }
            } elseif (isset($condition['part'])) {
                $condition['column'] = $qualify($condition['column']);
                $condition[1] = $this->timeframeExpression($condition['column'], $condition['part']);
            } elseif ($type === null && is_string($condition[1] ?? null)) {
                $column = $qualify($condition[1]);
                $condition[1] = str_contains($column, '.') && preg_match('/^[\w.]+$/', $column)
                    ? $this->quoteIdentifier($column)
                    : $column;
            }
        }

        unset($condition);

        foreach ($query->orderBy as &$order) {
            if (!isset($order['type'])) {
                $order[0] = $qualify($order[0]);
            }
        }

        unset($order);

        $aliases = $query->selectedAliases();
        $qualifyUnlessAlias = fn(string $column) => isset($aliases[$column]) ? $column : $qualify($column);

        $query->groupBy = array_map($qualifyUnlessAlias, $query->groupBy);
        $query->having = $query->renameHavingColumns($query->having, $qualifyUnlessAlias);
    }

    /**
     * Build a relation condition again when its parent table is referred to by another name
     *
     * @param array $condition
     * @param array<string, string> $references
     * @return array
     */
    private function renameParent(array $condition, array $references): array
    {
        $parent = $references[$condition['parent']] ?? $condition['parent'];

        if ($parent !== $condition['parent']) {
            [$subquery, $bindings] = $condition['build']($this, $parent);
            $condition = ['subquery' => "{$subquery} LIMIT 1", 'bindings' => $bindings, 'parent' => $parent] + $condition;
        }

        return $condition;
    }

    /**
     * Point the columns a subquery takes from the outer query to the new names of the outer tables
     *
     * @param BaseBuilder $query
     * @param array<string, string> $references
     * @return BaseBuilder
     */
    private function renameOuterTables(BaseBuilder $query, array $references): BaseBuilder
    {
        $own = array_map($query->referenceOf(...), [$query->table, ...array_column($query->joins, 'table')]);
        $renamed = array_filter(
            $references,
            fn(string $name, string $table) => $name !== $table && !in_array($table, $own, true),
            ARRAY_FILTER_USE_BOTH
        );

        if ($renamed !== []) {
            $query = clone $query;
            $this->qualifyColumns($query, $renamed, '', []);

            foreach ($query->unions as &$union) {
                $union['query'] = $this->renameOuterTables($union['query'], $renamed);
            }
        }

        return $query;
    }

    /**
     * Filter records that have at least one related record in the given relationship
     * with optional conditions
     *
     * @param string $relation
     * @param callable|null $callback
     * @return self
     */
    public function ifExists(string $relation, ?callable $callback = null): self
    {
        return $this->present($relation, $callback);
    }

    /**
     * Filter records that don't have any related records in the given relationship
     * with optional conditions
     *
     * @param string $relation
     * @param callable|null $callback
     * @return self
     */
    public function ifNotExists(string $relation, ?callable $callback = null): self
    {
        return $this->absent($relation, $callback);
    }

    /**
     * Lazily executes the query and yields one model instance at a time.
     *
     * @return \Generator
     * @throws PDOException
     */
    private function fetchLazy(): \Generator
    {
        $encrypted = $this->attributesToEncrypt();

        foreach ($this->fetchRows() as $row) {
            yield $this->hydrate($row, $encrypted);
        }
    }

    /**
     * Turn a row into a model that carries this query's settings
     *
     * @param array $row
     * @param array $encrypted
     * @return Model
     */
    private function hydrate(array $row, array $encrypted = []): object
    {
        $model = new $this->modelClass($row);

        if ($this->withoutHooks) {
            $model->withoutHook();
        }

        if ($this->connectionName !== null) {
            $model->setConnectionName($this->connectionName);
        }

        $this->encryptModelAttributes($model, $encrypted);
        $model->setOriginalAttributes($model->getAttributes());

        return $model;
    }

    /**
     * Get the attributes this query returns encrypted
     *
     * @return array
     */
    protected function attributesToEncrypt(): array
    {
        return $this->needsEncryption() && $this->takeWithoutEncryption
            ? $this->getEncryptedAttributes()
            : [];
    }

    /**
     * Execute the query and return a collection of model instances.
     *
     * @return Collection
     */
    public function get(): Collection
    {
        $models = [];

        foreach ($this->fetchLazy() as $model) {
            $models[] = $model;
        }

        $collection = new Collection($this->modelClass, $models);

        unset($models);

        if (!empty($this->eagerLoad)) {
            $this->eagerLoadRelations($collection);
        }

        return $collection;
    }

    /**
     * Check if the model needs encryption
     *
     * @return bool
     */
    protected function needsEncryption(): bool
    {
        return is_subclass_of($this->modelClass, Encryptable::class);
    }

    /**
     * Get encrypted attributes for the model
     *
     * @return array
     */
    protected function getEncryptedAttributes(): array
    {
        return $this->needsEncryption()
            ? app($this->modelClass)->getEncryptedProperties()
            : [];
    }

    /**
     * Encrypt attributes for a single model
     *
     * @param Model $model
     * @param array $attributes
     * @return void
     */
    protected function encryptModelAttributes($model, array $attributes): void
    {
        foreach ($attributes as $attribute) {
            if (in_array($model->getAttributes()[$attribute] ?? null, [null, ''], true)) {
                continue;
            }

            $model->$attribute = encrypt($model->$attribute);
        }
    }

    /**
     * Attach models to the parent (many-to-many relationship)
     *
     * @param mixed $ids
     * @param array $pivotData
     * @return int
     */
    public function link($ids, array $pivotData = []): int
    {
        if (empty($this->relationInfo)) {
            throw new \BadMethodCallException("Relationship metadata not found");
        }

        $pivotTable = $this->relationInfo['pivotTable'];
        $foreignKey = $this->relationInfo['foreignKey'];
        $relatedKey = $this->relationInfo['relatedKey'];
        $parentKey = $this->relationInfo['parentKey'] ?? null;

        if (empty($pivotTable) || empty($foreignKey) || empty($relatedKey)) {
            throw new \RuntimeException("bindToMany() relationship metadata is incomplete");
        }

        if (empty($parentKey)) {
            throw new \RuntimeException(
                "Cannot link - parent model has no primary key value. " .
                    "Did you remember to save the model before creating relationships?"
            );
        }

        $ids = is_array($ids) ? $ids : [$ids];

        foreach (array_keys($pivotData) as $column) {
            $this->assertValidWriteIdentifier($column);
        }

        $this->assertPivotDataDoesNotOverrideRelationshipKeys($pivotData, $foreignKey, $relatedKey);

        if ($ids === []) {
            return 0;
        }

        $columns = implode(', ', $this->wrapColumns([$foreignKey, $relatedKey, ...array_keys($pivotData)]));
        $placeholders = implode(', ', array_fill(0, count($pivotData) + 2, '?'));
        $sql = "INSERT INTO {$this->wrapTable($pivotTable)} ({$columns}) VALUES ({$placeholders})";

        try {
            return $this->atomically(function () use ($sql, $ids, $parentKey, $pivotData) {
                $stmt = $this->pdo->prepare($sql);
                $rows = 0;

                foreach ($ids as $id) {
                    $this->bindValuesInOrder($stmt, [$parentKey, $id, ...array_values($pivotData)]);
                    $stmt->execute();
                    $rows += $stmt->rowCount();
                }

                return $rows;
            });
        } catch (\PDOException $e) {
            throw new \RuntimeException("Failed to create relationship: " . $e->getMessage());
        }
    }

    /**
     * Get the db connection
     *
     * @return \PDO
     */
    public function getConnection()
    {
        return $this->pdo;
    }

    /**
     * Detach models from the parent (many-to-many relationship)
     *
     * @param mixed $ids
     * @return int
     */
    public function unlink($ids = null): int
    {
        if (empty($this->relationInfo)) {
            throw new \BadMethodCallException("Relationship metadata not found");
        }

        $pivotTable = $this->relationInfo['pivotTable'];
        $foreignKey = $this->relationInfo['foreignKey'];
        $relatedKey = $this->relationInfo['relatedKey'];
        $parentKey = $this->relationInfo['parentKey'] ?? null;

        if (empty($parentKey)) {
            throw new \RuntimeException("Cannot unlink - parent model has no primary key value");
        }

        $connection = $this->getConnection();
        $sql = "DELETE FROM {$this->wrapTable($pivotTable)} WHERE {$this->wrapColumn($foreignKey)} = ?";
        $params = [$parentKey];

        if (!is_null($ids)) {
            $ids = is_array($ids) ? array_values($ids) : [$ids];

            if ($ids === []) {
                return 0;
            }

            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $sql .= " AND {$this->wrapColumn($relatedKey)} IN ({$placeholders})";
            $params = array_merge($params, $ids);
        }

        try {
            $stmt = $connection->prepare($sql);
            $this->bindValuesInOrder($stmt, $params);
            $stmt->execute();

            return $stmt->rowCount();
        } catch (\PDOException $e) {
            throw new \RuntimeException("Failed to unlink relationship: " . $e->getMessage());
        }
    }

    /**
     * Sync pivot table data with detach mode
     *
     * @param mixed $ids
     * @param bool $detaching
     * @return array
     */
    public function relate($ids, bool $detaching = true): array
    {
        if (empty($this->relationInfo)) {
            throw new \BadMethodCallException("Relationship metadata not found");
        }

        $pivotTable = $this->relationInfo['pivotTable'];
        $foreignKey = $this->relationInfo['foreignKey'];
        $relatedKey = $this->relationInfo['relatedKey'];
        $parentKey = $this->relationInfo['parentKey'] ?? null;

        if (empty($parentKey)) {
            throw new \RuntimeException("Cannot sync - parent model has no primary key value");
        }

        $ids = $this->normalizeSyncIds($ids);

        // Validate every pivot column before detaching anything
        foreach ($ids as $pivotData) {
            $pivotData = (array) $pivotData;
            foreach (array_keys($pivotData) as $column) {
                $this->assertValidWriteIdentifier($column);
            }
            $this->assertPivotDataDoesNotOverrideRelationshipKeys($pivotData, $foreignKey, $relatedKey);
        }

        return $this->atomically(function () use ($ids, $detaching, $pivotTable, $foreignKey, $relatedKey, $parentKey) {
            $currentIds = $this->getCurrentRelatedIds($pivotTable, $foreignKey, $relatedKey, $parentKey);

            $changes = [
                'attached' => [],
                'detached' => [],
                'updated' => []
            ];

            if ($detaching) {
                $detachIds = array_diff($currentIds, array_keys($ids));

                if (!empty($detachIds)) {
                    $this->unlink($detachIds);
                    $changes['detached'] = $detachIds;
                }
            }

            $linked = array_map(strval(...), $currentIds);

            foreach ($ids as $id => $pivotData) {
                if (!in_array((string) $id, $linked, true)) {
                    $this->link([$id], $pivotData);
                    $changes['attached'][$id] = $pivotData;
                } elseif (!empty($pivotData)) {
                    $this->updatePivot($id, $pivotData, $pivotTable, $foreignKey, $relatedKey, $parentKey);
                    $changes['updated'][$id] = $pivotData;
                }
            }

            return $changes;
        });
    }

    /**
     * Normalize sync
     *
     * @param mixed $ids
     * @return array
     */
    protected function normalizeSyncIds($ids): array
    {
        if ($ids instanceof \Traversable) {
            $ids = iterator_to_array($ids);
        }

        if (!is_array($ids)) {
            return array_fill_keys((array)$ids, []);
        }

        $normalized = [];
        foreach ($ids as $key => $value) {
            if (is_array($value)) {
                $normalized[$key] = $value;
            } else {
                $normalized[$value] = [];
            }
        }

        return $normalized;
    }

    /**
     * Get the current related ids
     *
     * @param string $pivotTable
     * @param string $foreignKey
     * @param string $relatedKey
     * @param mixed $parentKey
     * @return array
     */
    protected function getCurrentRelatedIds(string $pivotTable, string $foreignKey, string $relatedKey, $parentKey): array
    {
        $connection = $this->getConnection();
        $stmt = $connection->prepare(
            "SELECT {$this->wrapColumn($relatedKey)} FROM {$this->wrapTable($pivotTable)}"
            . " WHERE {$this->wrapColumn($foreignKey)} = ?"
        );
        $stmt->execute([$parentKey]);

        return $stmt->fetchAll(\PDO::FETCH_COLUMN, 0);
    }

    /**
     * Update the pivot table data
     *
     * @param mixed $id
     * @param array $pivotData
     * @param string $pivotTable
     * @param string $foreignKey
     * @param string $relatedKey
     * @param mixed $parentKey
     * @return int
     */
    protected function updatePivot($id, array $pivotData, string $pivotTable, string $foreignKey, string $relatedKey, $parentKey): int
    {
        $connection = $this->getConnection();
        $sets = [];
        $params = [];

        foreach ($pivotData as $key => $value) {
            $this->assertValidWriteIdentifier($key);
            $this->assertPivotDataDoesNotOverrideRelationshipKeys([$key => $value], $foreignKey, $relatedKey);
            $sets[] = "{$this->wrapColumn($key)} = ?";
            $params[] = $value;
        }

        $params[] = $parentKey;
        $params[] = $id;

        $sql = "UPDATE {$this->wrapTable($pivotTable)} SET " . implode(', ', $sets) .
            " WHERE {$this->wrapColumn($foreignKey)} = ? AND {$this->wrapColumn($relatedKey)} = ?";

        $stmt = $connection->prepare($sql);
        $this->bindValuesInOrder($stmt, $params);
        $stmt->execute();

        return $stmt->rowCount();
    }

    /**
     * Prevent caller-supplied pivot attributes from changing relation endpoints
     *
     * @param array $pivotData
     * @param string $foreignKey
     * @param string $relatedKey
     * @return void
     */
    protected function assertPivotDataDoesNotOverrideRelationshipKeys(array $pivotData, string $foreignKey, string $relatedKey): void
    {
        foreach ([$foreignKey, $relatedKey] as $relationshipKey) {
            if (array_key_exists($relationshipKey, $pivotData)) {
                throw new \InvalidArgumentException(
                    "Pivot data cannot override relationship key '{$relationshipKey}'."
                );
            }
        }
    }

    /**
     * Get the parent key value for the relationship
     *
     * @return string
     */
    protected function getParentKey(): string
    {
        return $this->getModel()->getParentKey();
    }

    /**
     * Get the data without calling the eager loading
     *
     * @return static
     */
    public function withoutEagerLoad(): self
    {
        $clone = clone $this;
        $clone->eagerLoad = [];
        $clone->suppressEagerLoad = true;

        return $clone;
    }

    /**
     * Eager load the relationships for the collection
     *
     * @param Collection $collection
     * @return void
     */
    protected function eagerLoadRelations(Collection $collection): void
    {
        $relations = $this->eagerLoad;

        $aggregates = array_map($this->parseAggregate(...), array_combine(array_keys($relations), array_keys($relations)));
        $order = fn(string $name) => [isset($aggregates[$name]), substr_count($aggregates[$name][2] ?? $name, '.')];

        uksort($relations, fn($a, $b) => $order($a) <=> $order($b));

        foreach ($relations as $relation => $constraint) {
            if (isset($aggregates[$relation])) {
                [$function, $column, $aggregated] = $aggregates[$relation];
                $this->loadRelationAggregate($collection, $aggregated, $function, $column, $constraint);
                continue;
            }

            if (str_contains($relation, '.')) {
                $this->loadNestedRelations($collection, $relation, $constraint);
            } else {
                $this->loadRelation($collection, $relation, $constraint);
            }
        }
    }

    /**
     * Load nested relationships (e.g., 'posts.comments')
     *
     * @param Collection $collection
     * @param string $nestedRelation
     * @param callable|null $constraint
     * @return void
     */
    protected function loadNestedRelations(Collection $collection, string $nestedRelation, ?callable $constraint = null): void
    {
        [$relations, $finalColumns] = $this->parseNestedRelationWithColumns($nestedRelation);
        $relationPath = implode('.', $relations);

        // Create constraint with column selection if specified
        $finalConstraint = !empty($finalColumns)
            ? $this->createColumnConstraint($constraint, $finalColumns)
            : $constraint;

        [$allRelatedModels, $relatedModelClass, $nestedPath] = $this->collectNestedRelatedModels(
            $collection,
            $relationPath
        );

        if (!empty($allRelatedModels) && $relatedModelClass) {
            $relatedCollection = new Collection($relatedModelClass, $allRelatedModels);

            if (str_contains($nestedPath, '.')) {
                $this->loadNestedRelations($relatedCollection, $nestedPath, $finalConstraint);
            } else {
                $this->loadRelation($relatedCollection, $nestedPath, $finalConstraint);
            }
        }
    }

    /**
     * Load relationships along with the results of the query
     *
     * @param string|array $relations
     * @param callable|null $callback
     * @return $this
     */
    public function load($relations, ?callable $callback = null): self
    {
        if (is_string($relations)) {
            $relations = [$relations];
        }

        foreach ($relations as $key => $value) {
            $this->embed(
                is_string($key) ? $key : $value,
                $this->isCallback($value) ? $value : $callback
            );
        }

        return $this;
    }

    /**
     * Load the embedded relationships onto models that were already read
     *
     * @internal
     * @param array<int, Model> $models
     * @return void
     */
    public function loadOnto(array $models): void
    {
        $this->eagerLoadRelations(new Collection($this->modelClass, $models));
    }

    /**
     * Reload the current model instance with fresh attributes from the database.
     *
     * @param string|array $relations
     * @return Model|null
     */
    public function fresh($relations = []): ?Model
    {
        $model = $this->first();

        if (!$model) {
            return null;
        }

        $freshQuery = $this->getModel()->newQuery();
        $freshQuery->trashed = $this->trashed;

        $freshModel = $freshQuery
            ->where($model->getKeyName(), $model->getKey())
            ->embed($relations)
            ->first();

        return $freshModel;
    }

    /**
     * Find a model by its primary key.
     *
     * @param mixed $id
     * @return mixed
     */
    public function find($id)
    {
        $key = $this->getModel()->getKeyName();

        $query = (clone $this)->groupConditions();

        if ($query->joins !== []) {
            $key = "{$this->tableReference()}.{$key}";
        }

        if (is_array($id)) {
            return $query->whereIn($key, $id)->get();
        }

        return $query->where($key, $id)->first();
    }

    /**
     * Find a model by its primary key, or abort the request when it or any of several is missing
     *
     * @param mixed $id
     * @param int $code
     * @param string $message
     * @return mixed
     * @throws \Phaseolies\Http\Exceptions\HttpException|\Phaseolies\Http\Exceptions\HttpResponseException
     */
    public function findOrAbort($id, int $code = 404, string $message = '')
    {
        $found = $this->find($id);

        if ($found === null || ($found instanceof Collection && !$this->holdsEveryKey($found, $id))) {
            abort($code, $message);
        }

        return $found;
    }

    /**
     * Check if the models found cover every primary key that was asked for
     *
     * @param Collection $models
     * @param array $ids
     * @return bool
     */
    private function holdsEveryKey(Collection $models, array $ids): bool
    {
        $wanted = array_unique(array_map($this->relationKey(...), $ids));
        $keys = [];

        foreach ($models as $model) {
            $keys[(string) $model->getKey()] = true;
        }

        return count(isset($keys['']) ? $models->all() : $keys) >= count($wanted);
    }

    /**
     * Delete records by their primary keys.
     *
     * On a soft-deletable model the rows are soft-deleted instead.
     *
     * @param mixed ...$ids
     * @return int
     * @throws PDOException
     */
    public function purge(...$ids): int
    {
        $ids = is_array($ids[0] ?? null) ? array_values($ids[0]) : $ids;

        if (empty($ids)) {
            return 0;
        }

        $reference = $this->joins === [] ? '' : $this->tableReference() . '.';
        $query = (clone $this)->groupConditions();
        $query->whereIn($reference . $this->getModel()->getKeyName(), $ids);

        if (!$this->shouldSoftDelete()) {
            return $query->runWrite()->rowCount();
        }

        $column = $this->getSoftDeleteColumn();
        $attributes = [$column => (string) now()];

        if ($this->getModel()->usesTimestamps()) {
            $attributes['updated_at'] = $attributes[$column];
        }

        return $query->whereNull($reference . $column)->runUpdate($attributes)->rowCount();
    }

    /**
     * Load a specific relation for the collection
     *
     * @param Collection $collection
     * @param string $relation
     * @param callable|null $constraint
     * @return void
     */
    protected function loadRelation(Collection $collection, string $relation, $constraint = null): void
    {
        foreach ($this->relationQueries($collection->all(), $relation) as [$query, $models]) {
            $this->constrainRelated($query, is_callable($constraint) ? $constraint : null);

            $owner = $models[0];
            $relationType = $owner->getLastRelationType();
            $foreignKey = $owner->getLastForeignKey();

            if ($relationType === 'bindToMany') {
                $this->loadManyToManyRelation($models, $relation, $query);
                continue;
            }

            $localKey = $owner->getLastLocalKey();
            $this->ensureRequiredKeysInSelection($query, $foreignKey, $query->getModel()->getKeyName());

            $grouped = [];

            foreach ($query->getForParents("{$query->tableReference()}.{$foreignKey}", $this->parentKeys($models, $localKey)) as $related) {
                $grouped[$this->relationKey($related->{$foreignKey})][] = $related;
            }

            foreach ($models as $model) {
                $items = $grouped[$this->relationKey($model->{$localKey})] ?? [];

                $model->setRelation(
                    $relation,
                    $relationType === 'linkOne' || $relationType === 'bindTo'
                        ? ($items[0] ?? null)
                        : new Collection($query->modelClass, $items)
                );
            }
        }
    }

    /**
     * Load a many to many relation, along with the pivot row of each related model
     *
     * @param array<int, Model> $models
     * @param string $relation
     * @param self $query
     * @return void
     */
    private function loadManyToManyRelation(array $models, string $relation, self $query): void
    {
        $foreignKey = $models[0]->getLastForeignKey();
        $pivotTable = $models[0]->getLastPivotTable();
        $pivotColumns = $query->getTableColumns($pivotTable);
        $related = $query->tableReference();

        $this->joinPivot($query, $models[0], $pivotColumns);

        $query->fields = [
            ...array_map(
                fn($field) => preg_match('/^(?:\*|\w+(?:\s+as\s+\w+)?)$/i', $field) ? "{$related}.{$field}" : $field,
                $query->fields
            ),
            ...array_map(fn($column) => "{$pivotTable}.{$column} as pivot_{$column}", $pivotColumns),
        ];

        $keyName = $models[0]->getKeyName();
        $grouped = [];

        foreach ($query->getForParents("{$pivotTable}.{$foreignKey}", $this->parentKeys($models, $keyName)) as $result) {
            $pivot = [];

            foreach ($pivotColumns as $column) {
                $pivot[$column] = $result["pivot_{$column}"];
                unset($result["pivot_{$column}"]);
            }

            $result->setAttribute('pivot', (object) $pivot);
            $grouped[$this->relationKey($pivot[$foreignKey])][] = $result;
        }

        foreach ($models as $model) {
            $model->setRelation(
                $relation,
                new Collection($query->modelClass, $grouped[$this->relationKey($model->{$keyName})] ?? [])
            );
        }
    }

    /**
     * Join the pivot table of a many to many relation to the query for its related models
     *
     * @param self $query
     * @param Model $owner
     * @param array<int, string>|null $pivotColumns
     * @return void
     */
    private function joinPivot(self $query, Model $owner, ?array $pivotColumns = null): void
    {
        $pivotTable = $owner->getLastPivotTable();
        $related = $query->tableReference();

        $shared = array_intersect($pivotColumns ?? $query->getTableColumns($pivotTable), $query->getTableColumns());
        $this->qualifyColumns($query, [$related => $related], $related, $shared);

        $query->join(
            $pivotTable,
            "{$pivotTable}.{$owner->getLastRelatedKey()}",
            '=',
            "{$related}.{$query->getModel()->getKeyName()}"
        );
    }

    /**
     * Get the queries that load a relation, each with the models it is for.
     *
     * @param array<int, Model> $models
     * @param string $relation
     * @return array<int, array{0: self, 1: array<int, Model>}>
     */
    private function relationQueries(array $models, string $relation): array
    {
        $first = $models[0] ?? null;

        if (!$first || !method_exists($first, $relation)) {
            return [];
        }

        $query = $this->relationQuery($first, $relation);

        if (
            $query->fields === ['*'] && $query->conditions === [] && $query->joins === [] && $query->orderBy === []
            && $query->groupBy === [] && $query->having === [] && $query->limit === null && $query->offset === null && $query->eagerLoad === []
        ) {
            return [[$query, $models]];
        }

        $queries = [];

        foreach ($models as $model) {
            $query = $this->relationQuery($model, $relation);
            $signature = $query->toSql() . "\0" . serialize(array_map($this->normalizeBinding(...), $query->getSelectBindings()));

            $queries[$signature][0] ??= $query;
            $queries[$signature][1][] = $model;
        }

        return array_values($queries);
    }

    /**
     * Get the query of a relation as its method defines it, without the tie to one model
     *
     * @param Model $model
     * @param string $relation
     * @return self
     * @throws \BadMethodCallException
     */
    private function relationQuery(Model $model, string $relation): self
    {
        $query = method_exists($model, $relation) ? $model->$relation() : null;

        if (!$query instanceof self) {
            throw new \BadMethodCallException("Relationship {$relation} does not exist on model " . get_class($model));
        }

        $query->assertWithoutUnion("load or check the relation \"{$relation}\"");
        $query->relationScope = null;

        return $query;
    }

    /**
     * Run a constraint callback, keeping its conditions apart from the relation's own
     *
     * @param self $query
     * @param callable|null $constraint
     * @return void
     */
    private function constrainRelated(self $query, ?callable $constraint): void
    {
        if ($constraint === null) {
            return;
        }

        $own = $query->groupConditions()->conditions;
        $query->conditions = [];
        $ownHaving = $query->groupHaving()->having;
        $query->having = [];

        $constraint($query);
        $query->assertWithoutUnion('limit a relation');

        if ($own !== []) {
            $query->conditions = [...$own, ...$query->groupConditions()->conditions];
        }

        $query->having = [...$ownHaving, ...$query->groupHaving()->having];
    }

    /**
     * Get the distinct values that tie the models to their related rows
     *
     * @param array<int, Model> $models
     * @param string $column
     * @return array
     */
    private function parentKeys(array $models, string $column): array
    {
        $keys = [];

        foreach ($models as $model) {
            $value = $model->{$column};

            if ($value !== null) {
                $keys[$this->relationKey($value)] = $value;
            }
        }

        return array_values($keys);
    }

    /**
     * Get the array key that related rows are grouped by for a column value
     *
     * @param mixed $value
     * @return string
     */
    private function relationKey(mixed $value): string
    {
        return (string) $this->normalizeBinding($value);
    }

    /**
     * Get the rows whose column holds one of the parent keys, reading the keys in chunks
     *
     * @param string $column
     * @param array $keys
     * @return \Generator<int, Model>
     */
    private function getForParents(string $column, array $keys): \Generator
    {
        foreach (array_chunk($keys, self::PARENT_KEYS_PER_QUERY) as $chunk) {
            yield from $this->scopedToParents($column, $chunk)->getPerParent($column, count($chunk))->all();
        }
    }

    /**
     * Get a copy of the query limited to rows whose column holds one of the parent keys
     *
     * @param string $column
     * @param array $keys
     * @return static
     */
    private function scopedToParents(string $column, array $keys): static
    {
        $query = clone $this;
        $query->relationScope = [
            $this->quoteIdentifier($column) . ' IN (' . implode(', ', array_fill(0, count($keys), '?')) . ')',
            $keys,
        ];

        return $query;
    }

    /**
     * Execute the query, applying its limit and offset to each parent rather than to all of them
     *
     * @param string $column
     * @param int $parents
     * @return Collection
     */
    private function getPerParent(string $column, int $parents): Collection
    {
        $limit = $this->limit !== null && $this->limit >= 0 ? $this->limit : null;
        $offset = $this->offset ?? 0;

        if ($parents === 1 || $this->groupBy !== [] || $this->having !== [] || ($limit === null && $offset === 0)) {
            return $this->get();
        }

        $query = clone $this;

        if ($query->fields === ['*'] && $query->joins !== []) {
            $query->fields = ["{$this->tableReference()}.*"];
        }

        $query->lock = null;

        $encrypted = $this->attributesToEncrypt();
        $models = [];

        foreach ($query->perParentStatements($column, $limit, $offset) as [$sql, $bindings]) {
            $stmt = $this->pdo->prepare($sql);
            $this->bindValuesInOrder($stmt, $bindings);
            $stmt->execute();

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                unset($row['doppar_row']);
                $models[] = $this->hydrate($row, $encrypted);
            }
        }

        $collection = new Collection($this->modelClass, $models);

        if (!empty($this->eagerLoad)) {
            $this->eagerLoadRelations($collection);
        }

        return $collection;
    }

    /**
     * Get the statements that read a limited number of rows for each parent key
     *
     * @param string $column
     * @param int|null $limit
     * @param int $offset
     * @return \Generator<int, array{0: string, 1: array}>
     */
    private function perParentStatements(string $column, ?int $limit, int $offset): \Generator
    {
        if (!$this->supportsWindowFunctions()) {
            foreach (array_chunk($this->relationScope[1], self::PARENT_KEYS_PER_UNION) as $keys) {
                $queries = array_map(fn($key) => $this->scopedToParents($column, [$key]), $keys);

                yield [
                    implode(' UNION ALL ', array_map(fn(self $query) => "({$query->toSql()})", $queries)),
                    array_merge(...array_map(fn(self $query) => $query->getSelectBindings(), $queries)),
                ];
            }

            return;
        }

        $query = clone $this;
        $query->fields[] = $this->interpolateRawBindings(
            "ROW_NUMBER() OVER (PARTITION BY {$this->quoteIdentifier($column)}{$this->compileOrderBy()}) as doppar_row",
            $this->getOrderBindings()
        );
        $query->orderBy = [];
        $query->limit = null;
        $query->offset = null;

        yield [
            "SELECT * FROM ({$query->toSql()}) AS doppar_ranked WHERE doppar_row > {$offset}"
                . ($limit === null ? '' : ' AND doppar_row <= ' . ($offset + $limit))
                . ' ORDER BY doppar_row',
            $query->getSelectBindings(),
        ];
    }

    /**
     * Check if the database server has window functions, which MySQL 5.7 and MariaDB 10.1 lack
     *
     * @return bool
     */
    private function supportsWindowFunctions(): bool
    {
        if ($this->getDriver() !== 'mysql') {
            return true;
        }

        $version = (string) $this->pdo->getAttribute(PDO::ATTR_SERVER_VERSION);

        return preg_match('/([\d.]+)-MariaDB/i', $version, $mariaDb) === 1
            ? version_compare($mariaDb[1], '10.2', '>=')
            : version_compare($version, '8.0', '>=');
    }

    /**
     * Add relationship counts to be loaded with the query
     *
     * @param string|array $relations
     * @param callable|null $callback
     * @return self
     */
    public function embedCount($relations, ?callable $callback = null): self
    {
        return $this->embedAggregate('count', $relations, $callback);
    }

    /**
     * Add the sum of a column of related records to be loaded with the query
     *
     * @param string|array $relations
     * @param string $column
     * @param callable|null $callback
     * @return self
     */
    public function embedSum($relations, string $column, ?callable $callback = null): self
    {
        return $this->embedAggregate('sum', $relations, $callback, $column);
    }

    /**
     * Add the average of a column of related records to be loaded with the query
     *
     * @param string|array $relations
     * @param string $column
     * @param callable|null $callback
     * @return self
     */
    public function embedAvg($relations, string $column, ?callable $callback = null): self
    {
        return $this->embedAggregate('avg', $relations, $callback, $column);
    }

    /**
     * Add the lowest value of a column of related records to be loaded with the query
     *
     * @param string|array $relations
     * @param string $column
     * @param callable|null $callback
     * @return self
     */
    public function embedMin($relations, string $column, ?callable $callback = null): self
    {
        return $this->embedAggregate('min', $relations, $callback, $column);
    }

    /**
     * Add the highest value of a column of related records to be loaded with the query
     *
     * @param string|array $relations
     * @param string $column
     * @param callable|null $callback
     * @return self
     */
    public function embedMax($relations, string $column, ?callable $callback = null): self
    {
        return $this->embedAggregate('max', $relations, $callback, $column);
    }

    /**
     * Add an aggregate of one or more relations to be loaded with the query
     *
     * @param string $function
     * @param string|array $relations
     * @param callable|null $callback
     * @param string|null $column
     * @return self
     */
    private function embedAggregate(string $function, string|array $relations, ?callable $callback, ?string $column = null): self
    {
        if ($column !== null) {
            $this->assertValidIdentifier($column);
            $function .= "({$column})";
        }

        foreach ((array) $relations as $key => $value) {
            if ($this->isCallback($value)) {
                $this->eagerLoad["{$function}:{$key}"] = $value;
            } else {
                $this->eagerLoad["{$function}:{$value}"] = $callback;
            }
        }

        return $this;
    }

    /**
     * Split the name of an embedded aggregate into its function, column and relation
     *
     * @param string $name
     * @return array{0: string, 1: string|null, 2: string}|null
     */
    private function parseAggregate(string $name): ?array
    {
        if (!preg_match('/^(?:(count)|(sum|avg|min|max)\(([\w.]+)\)):(.+)$/', $name, $parts)) {
            return null;
        }

        [$relations] = $this->parseNestedRelationWithColumns($parts[4]);

        return [$parts[1] ?: $parts[2], $parts[3] ?: null, implode('.', $relations)];
    }

    /**
     * Load an aggregate of a relationship for a collection of models
     *
     * @param Collection $collection
     * @param string $relation
     * @param string $function
     * @param string|null $column
     * @param callable|null $constraint
     * @return void
     */
    protected function loadRelationAggregate(
        Collection $collection,
        string $relation,
        string $function,
        ?string $column = null,
        ?callable $constraint = null
    ): void {
        if (str_contains($relation, '.')) {
            [$models, $modelClass, $path] = $this->collectNestedRelatedModels($collection, $relation);

            if ($models !== [] && $modelClass) {
                $this->loadRelationAggregate(new Collection($modelClass, $models), $path, $function, $column, $constraint);
            }

            return;
        }

        $segments = explode('.', $column ?? '');
        $attribute = "{$relation}_{$function}" . ($column === null ? '' : '_' . end($segments));

        foreach ($this->relationQueries($collection->all(), $relation) as [$query, $models]) {
            $this->constrainRelated($query, $constraint);
            $query->assertWithoutHaving('embed' . ucfirst($function) . '() a relation');

            $owner = $models[0];
            $manyToMany = $owner->getLastRelationType() === 'bindToMany';
            $localKey = $manyToMany ? $owner->getKeyName() : $owner->getLastLocalKey();
            $parent = $query->tableReference() . '.' . $owner->getLastForeignKey();

            if ($manyToMany) {
                $this->joinPivot($query, $owner);
                $parent = $owner->getLastPivotTable() . '.' . $owner->getLastForeignKey();
            }

            $values = $query->aggregateForParents($parent, $this->parentKeys($models, $localKey), $function, $column);

            foreach ($models as $model) {
                $value = $values[$this->relationKey($model->{$localKey})] ?? null;
                $model->setLoadedAttribute($attribute, $this->aggregateValue($function, $value));
            }
        }
    }

    /**
     * Aggregate the rows of each parent key
     *
     * @param string $parent
     * @param array $keys
     * @param string $function
     * @param string|null $column
     * @return array<string, mixed>
     */
    private function aggregateForParents(string $parent, array $keys, string $function, ?string $column): array
    {
        if (
            $column !== null && $this->joins !== [] && !str_contains($column, '.')
            && in_array($column, $this->getTableColumns(), true)
        ) {
            $column = "{$this->tableReference()}.{$column}";
        }

        $expression = strtoupper($function) . '(' . ($column === null ? '*' : $this->wrapColumn($column)) . ')';
        $values = [];

        foreach (array_chunk($keys, self::PARENT_KEYS_PER_QUERY) as $chunk) {
            $query = $this->scopedToParents($parent, $chunk)->withoutGrouping();
            $query->fields = ["{$parent} as doppar_parent", "{$expression} as aggregate"];
            $query->groupBy = [$parent];
            $query->orderBy = [];
            $query->limit = null;
            $query->offset = null;
            $query->lock = null;

            foreach ($query->fetchRows() as $row) {
                $values[$this->relationKey($row['doppar_parent'])] = $row['aggregate'];
            }
        }

        return $values;
    }

    /**
     * Convert the raw value of an embedded aggregate, which is null when there was nothing to aggregate
     *
     * @param string $function
     * @param mixed $value
     * @return mixed
     */
    private function aggregateValue(string $function, mixed $value): mixed
    {
        return match (true) {
            $function === 'count' => (int) $value,
            $function === 'sum' => (float) $value,
            $value === null => null,
            is_string($value) && !is_numeric($value) => $value,
            default => (float) $value,
        };
    }

    /**
     * Get the model instance
     *
     * @return \Phaseolies\Database\Entity\Model
     */
    public function getModel(): Model
    {
        $model = app($this->modelClass);

        if ($this->connectionName !== null) {
            $model->setConnectionName($this->connectionName);
        }

        return $model;
    }

    /**
     * Add relationships to be eager loaded with optional column selection.
     *
     * Supports formats:
     * - 'comments' - load all columns
     * - 'comments:id,body' - load specific columns
     * - 'comments.reply' - nested relation, all columns
     * - 'comments.reply:id,body' - nested relation with column selection
     *
     * Note: Column selection is not supported for many-to-many (bindToMany) relations
     *
     * @param string|array $relations
     * @param callable|null $callback
     * @return self
     */
    public function embed($relations, ?callable $callback = null): self
    {
        if (is_string($relations)) {
            [$relationName, $columns] = $this->parseRelationWithColumns($relations);

            $constraint = !empty($columns)
                ? $this->createColumnConstraint($callback, $columns)
                : $callback;

            $this->eagerLoad[$relationName] = $constraint;
            return $this;
        }

        if (is_array($relations)) {
            foreach ($relations as $key => $value) {
                if ($this->isCallback($value)) {
                    // Format: ['comments' => function($q) { ... }]
                    [$relationName, $columns] = $this->parseRelationWithColumns($key);
                    $constraint = !empty($columns)
                        ? $this->createColumnConstraint($value, $columns)
                        : $value;
                    $this->eagerLoad[$relationName] = $constraint;
                } else {
                    // Format: ['comments:id,body'] or ['comments']
                    [$relationName, $columns] = $this->parseRelationWithColumns($value);
                    $constraint = !empty($columns)
                        ? $this->createColumnConstraint(null, $columns)
                        : null;
                    $this->eagerLoad[$relationName] = $constraint;
                }
            }
        }

        return $this;
    }

    /**
     * Execute the query and return the first result.
     *
     * @return mixed
     * @throws PDOException
     */
    public function first()
    {
        $row = $this->fetchFirstRow();

        if ($row === null) {
            return null;
        }

        $model = $this->hydrate($row, $this->attributesToEncrypt());

        if (!empty($this->eagerLoad) && !$this->suppressEagerLoad) {
            $this->eagerLoadRelations(new Collection($this->modelClass, [$model]));
        }

        return $model;
    }

    /**
     * Get the count of rows matching the current query.
     *
     * @param string $column
     * @return int
     * @throws PDOException
     */
    public function count(string $column = '*'): int
    {
        return parent::count($column);
    }

    /**
     * Get the copy of the query that an aggregate runs on
     *
     * @return static
     */
    protected function newAggregateQuery(): static
    {
        return $this->withoutEagerLoad();
    }

    /**
     * Check if the query does more than combining rows, which another union must not undo
     *
     * @return bool
     */
    protected function hasClausesOnUnion(): bool
    {
        return $this->trashed !== 'include' || parent::hasClausesOnUnion();
    }

    /**
     * Turn the query built so far into the first one of a union
     *
     * @return void
     */
    protected function becomeUnion(): void
    {
        $eagerLoad = $this->eagerLoad;

        parent::becomeUnion();

        $this->eagerLoad = $eagerLoad;
        $this->relationScope = null;
        $this->withoutSoftDeleteScope();
    }

    /**
     * Create the builder that collects the conditions of a nested group.
     *
     * @return static
     */
    protected function newNestedQuery(): static
    {
        $query = parent::newNestedQuery()->withoutSoftDeleteScope();
        $query->relationScope = null;
        $query->relationInfo = [];

        return $query;
    }

    /**
     * Paginate the query results.
     *
     * @param int|null $perPage
     * @return array
     */
    public function paginate(?int $perPage = null): array
    {
        return $this->paginateQuery($perPage ?? $this->rowPerPage);
    }

    /**
     * Paginate the query results without counting them.
     *
     * @param int|null $perPage
     * @return array
     */
    public function browse(?int $perPage = null): array
    {
        return $this->browseQuery($perPage ?? $this->rowPerPage);
    }

    /**
     * Get the key of the row that was just inserted
     *
     * @param array $attributes
     * @return mixed
     */
    protected function insertedId(array $attributes): mixed
    {
        return $attributes[$this->getModel()->getKeyName()] ?? parent::insertedId($attributes);
    }

    /**
     * Get the column an insert reads back from the database, if any
     *
     * @param array $attributes
     * @return string|null
     */
    protected function keyToReturn(array $attributes): ?string
    {
        if ($this->getDriver() !== 'pgsql') {
            return null;
        }

        $model = $this->getModel();
        $key = $model->getKeyName();

        return !isset($attributes[$key]) && $model->hasTableColumn($key) ? $key : null;
    }

    /**
     * Insert new records or update existing ones (upsert).
     *
     * @param array $values
     * @param array|string $uniqueBy
     * @param array|null $updateColumns
     * @param bool $ignoreErrors
     * @return int
     * @throws PDOException
     */
    public function upsert(array $values, array|string $uniqueBy, ?array $updateColumns = null, bool $ignoreErrors = false): int
    {
        if (empty($values) || !$this->stampsUpserts()) {
            return parent::upsert($values, $uniqueBy, $updateColumns, $ignoreErrors);
        }

        $columns = $this->validateUpsertRecords($values);
        $updateColumns ??= array_diff($columns, (array) $uniqueBy);

        if (!in_array('updated_at', $updateColumns, true)) {
            $updateColumns[] = 'updated_at';
        }

        $now = now();

        $values = array_map(function (array $record) use ($now) {
            $record['created_at'] ??= $now;
            $record['updated_at'] = $now;

            return $record;
        }, $values);

        return parent::upsert($values, $uniqueBy, $updateColumns, $ignoreErrors);
    }

    /**
     * Determine whether upsert() maintains the model's timestamps
     *
     * @return bool
     */
    private function stampsUpserts(): bool
    {
        static $timestamps = [];

        $timestamps[$this->modelClass] ??= (bool) $this->getClassProperty($this->modelClass, 'timeStamps');

        return $timestamps[$this->modelClass] && $this->getModel()->usesTimestamps();
    }

    /**
     * Update records in the database.
     *
     * @param array $attributes
     * @return bool
     */
    public function update(array $attributes): bool
    {
        $this->validateUpdateAttributes($attributes);

        if ($this->withHooks) {
            return $this->eachModelWithHooks(
                fn(Model $model) => $model->update($attributes)
            );
        }

        if (app($this->modelClass)->usesTimestamps()) {
            $attributes['updated_at'] ??= now();
        }

        return $this->performUpdate($attributes);
    }

    /**
     * @param string $table
     *
     * @return self
     */
    public function from(string $table): self
    {
        $this->table = $table;

        return $this;
    }

    /**
     * Delete records from the database.
     *
     * @return bool
     * @throws PDOException
     */
    public function delete(): bool
    {
        if ($this->withHooks) {
            return $this->eachModelWithHooks(
                fn(Model $model) => $model->delete()
            );
        }

        if ($this->shouldSoftDelete()) {
            $now = (string) now();

            return $this->writeSoftDeleteState($now, $now);
        }

        return parent::delete();
    }

    /**
     * Execute a raw SQL query and return the results as model instances.
     *
     * @param string $sql
     * @param array $bindings
     * @return Collection
     * @throws PDOException
     */
    public function useRaw(string $sql, array $bindings = []): Collection
    {
        try {
            $stmt = $this->pdo->prepare($sql);
            $this->bindValuesInOrder($stmt, $bindings);
            $stmt->execute();
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Convert results to model instances
            $models = array_map(fn(array $row) => $this->hydrate($row), $results);

            $collection = new Collection($this->modelClass, $models);

            // Eager load relationships if any
            if (!empty($this->eagerLoad)) {
                $this->eagerLoadRelations($collection);
            }

            return $collection;
        } catch (PDOException $e) {
            throw new PDOException("Database error: " . $e->getMessage());
        }
    }

    /**
     * Filter records that have at least one related record matching the given condition
     *
     * @param string $relation
     * @param string $column
     * @param mixed $operator
     * @param mixed $value
     * @return self
     */
    public function whereLinked($relation, $column, $operator = null, $value = null): self
    {
        if (func_num_args() === 3) {
            $value = $operator;
            $operator = '=';
        }

        return $this->present($relation, function ($query) use ($column, $operator, $value) {
            $query->where($column, $operator, $value);
        });
    }

    /**
     * Handle dynamic method calls into the builder.
     *
     * @param string $method
     * @param array $parameters
     * @return mixed
     */
    public function __call($method, $parameters)
    {
        if (method_exists($this->modelClass, $bindMethod = '__' . ucfirst($method))) {
            return $this->adjustBindQuery($bindMethod, $parameters);
        }

        return parent::__call($method, $parameters);
    }

    /**
     * Apply the given anonymous function on the current builder instance.
     *
     * @param string $bind
     * @param array $parameters
     * @return mixed
     */
    protected function adjustBindQuery($bind, $parameters)
    {
        return $this->getModel()->$bind($this, ...$parameters);
    }

    /**
     * Adds a dynamic search filter to a query based on given attributes and a search term.
     *
     * @param array $attributes
     * @param string $searchTerm
     * @return self
     */
    public function search(array $attributes, ?string $searchTerm = null): self
    {
        if ($searchTerm === null || $searchTerm === '') {
            return $this;
        }

        $searchQuery = function (Builder $query) use ($attributes, $searchTerm) {
            foreach ($attributes as $attribute) {
                if (str_contains($attribute, '.')) {
                    $parts = explode('.', $attribute);
                    $column = array_pop($parts);
                    $relation = implode('.', $parts);

                    $query->orPresent(
                        $relation,
                        fn(Builder $q) => $q->whereLike($column, $searchTerm)
                    );
                } else {
                    $query->orWhereLike($attribute, $searchTerm);
                }
            }
        };

        return $this->where($searchQuery);
    }

    /**
     * Get records and fix/normalize data
     *
     * @param callable $fixer
     * @param bool $saveChanges
     * @return Collection
     */
    public function repair(callable $fixer, bool $saveChanges = false): Collection
    {
        $results = $this->get();

        foreach ($results as $item) {
            $original = $item->getAttributes();
            $fixer($item);

            if ($saveChanges && $item->getAttributes() !== $original) {
                $item->save();
            }
        }

        return $results;
    }

    /**
     * Get records grouped by a callback result
     *
     * @param callable $callback
     * @return array
     */
    public function groupByCallback(callable $callback): array
    {
        $results = $this->get();
        $grouped = [];

        foreach ($results as $item) {
            $key = $callback($item);
            if (!isset($grouped[$key])) {
                $grouped[$key] = [];
            }
            $grouped[$key][] = $item;
        }

        return array_map(
            fn($items) => new Collection($this->modelClass, $items),
            $grouped
        );
    }

    /**
     * Partition results into two groups based on a callback
     *
     * @param callable $callback
     * @return array [matched, unmatched]
     */
    public function partition(callable $callback): array
    {
        $results = $this->get();
        $matched = [];
        $unmatched = [];

        foreach ($results as $item) {
            if ($callback($item)) {
                $matched[] = $item;
            } else {
                $unmatched[] = $item;
            }
        }

        return [
            new Collection($this->modelClass, $matched),
            new Collection($this->modelClass, $unmatched)
        ];
    }

    /**
     * Get records and apply transformations in pipeline
     *
     * @param array $transformers
     * @return Collection
     */
    public function pipeline(array $transformers): Collection
    {
        $results = $this->get();

        foreach ($transformers as $transformer) {
            $results = $transformer($results);
        }

        return $results;
    }

    /**
     * Sample random records using reservoir sampling (memory efficient)
     *
     * @param int $count
     * @return Collection
     */
    public function sample(int $count): Collection
    {
        $reservoir = [];
        $index = 0;

        $this->cursor(function ($item) use (&$reservoir, &$index, $count) {
            if ($index < $count) {
                $reservoir[] = $item;
            } else {
                $j = mt_rand(0, $index);
                if ($j < $count) {
                    $reservoir[$j] = $item;
                }
            }
            $index++;
        });

        return new Collection($this->modelClass, $reservoir);
    }

    /**
     * Execute multiple queries in parallel using promises
     *
     * @param array $queries
     * @return array
     */
    public function parallel(array $queries): array
    {
        $fibers = [];
        $results = [];

        foreach ($queries as $key => $queryCallback) {
            $query = clone $this;
            $queryCallback($query);

            $fibers[$key] = new \Fiber(function () use ($query) {
                return $query->get();
            });

            $fibers[$key]->start();
        }

        foreach ($fibers as $key => $fiber) {
            if (!$fiber->isTerminated()) {
                $results[$key] = $fiber->resume();
            } else {
                $results[$key] = $fiber->getReturn();
            }
        }

        return $results;
    }

    /**
     * Get records with validation errors
     *
     * @param array $rules
     * @return array [valid, invalid]
     */
    public function validate(array $rules): array
    {
        $results = $this->get();
        $valid = [];
        $invalid = [];

        foreach ($results as $item) {
            $errors = [];

            foreach ($rules as $field => $rule) {
                $value = $item->$field ?? null;

                if (is_callable($rule)) {
                    if (!$rule($value, $item)) {
                        $errors[$field] = "Validation failed for {$field}";
                    }
                } elseif ($rule === 'required' && empty($value)) {
                    $errors[$field] = "{$field} is required";
                }
            }

            if (empty($errors)) {
                $valid[] = $item;
            } else {
                $item->validation_errors = $errors;
                $invalid[] = $item;
            }
        }

        return [
            'valid' => new Collection($this->modelClass, $valid),
            'invalid' => new Collection($this->modelClass, $invalid)
        ];
    }

    /**
     * Get records and apply side effects without modifying them
     *
     * @param callable $callback
     * @return Collection
     */
    public function tap(callable $callback): Collection
    {
        $results = $this->get();

        $callback($results);

        return $results;
    }

    /**
     * Get records with their age/duration since a timestamp
     *
     * @param string $timestampColumn
     * @param string $unit (seconds, minutes, hours, days)
     * @return Collection
     */
    public function withAge(string $timestampColumn, string $unit = 'days'): Collection
    {
        $results = $this->get();
        $now = time();

        $divisors = [
            'seconds' => 1,
            'minutes' => 60,
            'hours' => 3600,
            'days' => 86400,
            'weeks' => 604800,
            'months' => 2592000,
            'years' => 31536000
        ];

        $divisor = $divisors[$unit] ?? 86400;

        foreach ($results as $item) {
            $timestamp = $item->$timestampColumn;
            $timestamp = $timestamp instanceof \DateTimeInterface
                ? $timestamp->getTimestamp()
                : strtotime((string) $timestamp);

            $item->age = $timestamp === false ? null : ($now - $timestamp) / $divisor;
            $item->age_unit = $unit;
        }

        return $results;
    }

    /**
     * Reset the builder state
     *
     * @return static
     */
    public function reset(): self
    {
        $this->eagerLoad = [];
        $this->trashed = 'exclude';

        return parent::reset();
    }
}
