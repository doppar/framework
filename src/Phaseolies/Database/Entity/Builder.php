<?php

namespace Phaseolies\Database\Entity;

use PDOStatement;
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
        $ok = true;

        $this->chunkById(500, function ($models) use ($callback, &$ok) {
            foreach ($models as $model) {
                if ($callback($model) === false) {
                    $ok = false;
                }
            }
        });

        return $ok;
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
        $query = clone $this;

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

        if (!method_exists($model, $relation)) {
            throw new \BadMethodCallException("Relationship {$relation} does not exist on model " . get_class($model));
        }

        $relationQuery = $model->$relation();
        $relationType = $model->getLastRelationType();
        $relatedModel = $model->getLastRelatedModel();

        $bindings = [];

        if ($relationType === 'bindToMany') {
            $subquery = $this->buildManyToManySubquery($model, $relatedModel, $callback, $bindings);
        } else {
            $subquery = $this->buildDirectRelationshipSubquery($model, $relatedModel, $callback, $bindings);
        }

        $subquery .= ' LIMIT 1';

        $this->conditions[] = [
            'type' => $type,
            'subquery' => $subquery,
            'bindings' => $bindings,
            'boolean' => $boolean
        ];

        return $this;
    }

    /**
     * Build subquery for many-to-many relationships
     *
     * @param Model $model
     * @param mixed $relatedModel
     * @param callable|null $callback
     * @param array $bindings
     * @return string
     */
    private function buildManyToManySubquery(Model $model, mixed $relatedModel, ?callable $callback, array &$bindings): string
    {
        $pivotTable = $model->getLastPivotTable();
        $foreignKey = $model->getLastForeignKey();
        $relatedKey = $model->getLastRelatedKey();
        $relatedTable = (new $relatedModel())->getTable();
        $relatedPrimaryKey = (new $relatedModel())->getKeyName();

        $quote = fn($identifier) => $this->quoteIdentifier($identifier);

        $usedNames = [$this->tableReference()];
        [$pivotSql, $pivot] = $this->subqueryTable($pivotTable, $usedNames);
        [$relatedSql, $related] = $this->subqueryTable($relatedTable, $usedNames);

        $relatedQuery = $this->buildRelatedSubqueryScope($relatedModel, $callback);
        $softDeleteConstraint = $relatedQuery->compileSoftDeleteConstraint($related);

        $subquery = "SELECT 1 FROM {$pivotSql}";

        // Join the related table when its columns are needed
        if ($callback || $softDeleteConstraint !== null) {
            $subquery .= " INNER JOIN {$relatedSql} ON {$quote($pivot)}.{$quote($relatedKey)} = {$quote($related)}.{$quote($relatedPrimaryKey)}";
        }

        $subquery .= " WHERE {$quote($pivot)}.{$quote($foreignKey)} = {$quote($this->tableReference())}.{$quote($model->getKeyName())}";

        if ($callback) {
            $subquery .= $this->compileCallbackConditions($relatedQuery, $relatedTable, $bindings, $related);
        }

        if ($softDeleteConstraint !== null) {
            $subquery .= " AND {$softDeleteConstraint}";
        }

        return $subquery;
    }

    /**
     * Build subquery for one-to-one and one-to-many relationships
     *
     * @param Model $model
     * @param mixed $relatedModel
     * @param callable|null $callback
     * @param array $bindings
     * @return string
     */
    private function buildDirectRelationshipSubquery(Model $model, mixed $relatedModel, ?callable $callback, array &$bindings): string
    {
        $foreignKey = $model->getLastForeignKey();
        $localKey = $model->getLastLocalKey();
        $relatedTable = (new $relatedModel())->getTable();

        $quote = fn($identifier) => $this->quoteIdentifier($identifier);

        $usedNames = [$this->tableReference()];
        [$relatedSql, $related] = $this->subqueryTable($relatedTable, $usedNames);

        $relatedQuery = $this->buildRelatedSubqueryScope($relatedModel, $callback);

        $subquery = "SELECT 1 FROM {$relatedSql}"
            . " WHERE {$quote($related)}.{$quote($foreignKey)} = {$quote($this->tableReference())}.{$quote($localKey)}";

        if ($callback) {
            $subquery .= $this->compileCallbackConditions($relatedQuery, $relatedTable, $bindings, $related);
        }

        if (($softDeleteConstraint = $relatedQuery->compileSoftDeleteConstraint($related)) !== null) {
            $subquery .= " AND {$softDeleteConstraint}";
        }

        return $subquery;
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
     * Build a query for the related model and run the user's callback on it,
     * so the subquery can read back its conditions and trashed mode.
     *
     * @param mixed $relatedModel
     * @param callable|null $callback
     * @return self
     */
    private function buildRelatedSubqueryScope(mixed $relatedModel, ?callable $callback): self
    {
        $relatedQuery = $relatedModel::query($this->connectionName);

        if ($callback) {
            $callback($relatedQuery);
        }

        return $relatedQuery;
    }

    /**
     * Compile the conditions a callback added to a related query into an
     * " AND (...)" fragment for a hand-built subquery.
     *
     * @param self $relatedQuery
     * @param string $relatedTable
     * @param array $bindings
     * @param string|null $reference
     * @return string
     */
    private function compileCallbackConditions(self $relatedQuery, string $relatedTable, array &$bindings, ?string $reference = null): string
    {
        $this->qualifyConditionColumns($relatedQuery, $relatedTable, $reference ?? $relatedTable);

        [$whereSql, $whereBindings] = $relatedQuery->buildConditionWhereClause();

        if ($whereSql === '') {
            return '';
        }

        $bindings = array_merge($bindings, $whereBindings);

        return " AND ({$whereSql})";
    }

    /**
     * Qualify the column names of a query's conditions, including those of
     * nested groups, with the name the subquery refers to the table by
     *
     * @param self $query
     * @param string $table
     * @param string $reference
     * @return void
     */
    private function qualifyConditionColumns(self $query, string $table, string $reference): void
    {
        foreach ($query->conditions as &$condition) {
            $type = $condition['type'] ?? null;

            if ($type === 'NESTED') {
                $this->qualifyConditionColumns($condition['query'], $table, $reference);
            } elseif ($type === null && is_string($condition[1] ?? null)) {
                if (preg_match('/^[A-Za-z_]\w*$/', $condition[1])) {
                    $condition[1] = $this->quoteIdentifier("{$reference}.{$condition[1]}");
                } elseif (preg_match('/^([A-Za-z_]\w*)\.([A-Za-z_]\w*)$/', $condition[1], $parts)) {
                    $qualifier = $parts[1] === $table ? $reference : $parts[1];
                    $condition[1] = $this->quoteIdentifier("{$qualifier}.{$parts[2]}");
                }
            }
        }
    }

    /**
     * Format conditions with AND/OR.
     *
     * @param array $conditionStrings
     * @return array
     */
    protected function formatConditions(array $conditionStrings): array
    {
        $formattedConditions = [];

        foreach ($this->conditions as $index => $condition) {
            // Handle nested conditions
            $hasType = isset($condition['type']);

            if ($hasType) {
                // Handle nested conditions
                if ($condition['type'] === 'NESTED') {
                    if ($index > 0) {
                        $formattedConditions[] = $condition['boolean'] ?? 'AND';
                    }
                    $formattedConditions[] = $conditionStrings[$index];
                }
                // Handle EXISTS/NOT EXISTS conditions
                elseif (in_array($condition['type'], ['EXISTS', 'NOT EXISTS'])) {
                    if ($index > 0) {
                        $formattedConditions[] = $condition['boolean'] ?? 'AND';
                    }
                    $formattedConditions[] = $conditionStrings[$index];
                }
                // Handle raw conditions
                elseif ($condition['type'] === 'RAW_WHERE') {
                    if ($index > 0) {
                        $formattedConditions[] = $condition['boolean'];
                    }
                    $formattedConditions[] = $conditionStrings[$index];
                }
            } else {
                // For regular conditions (without 'type' key)
                if ($index > 0) {
                    $formattedConditions[] = $condition[0]; // AND/OR
                }
                $formattedConditions[] = $conditionStrings[$index];
            }
        }

        return $formattedConditions;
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
        $model->setOriginalAttributes($model->getAttributes());

        if ($this->withoutHooks) {
            $model->withoutHook();
        }

        if ($this->connectionName !== null) {
            $model->setConnectionName($this->connectionName);
        }

        foreach ($encrypted as $attribute) {
            $model->$attribute = $model->$attribute
                ? encrypt($model->$attribute)
                : $model->$attribute;
        }

        return $model;
    }

    /**
     * Get the attributes this query returns encrypted
     *
     * @return array
     */
    private function attributesToEncrypt(): array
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
            $model->$attribute = $model->$attribute
                ? encrypt($model->$attribute)
                : $model->$attribute;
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

        if (!is_array($ids)) {
            $ids = [$ids];
        }

        foreach (array_keys($pivotData) as $column) {
            $this->assertValidWriteIdentifier($column);
        }

        $this->assertPivotDataDoesNotOverrideRelationshipKeys($pivotData, $foreignKey, $relatedKey);

        $rows = 0;
        $connection = $this->getConnection();

        foreach ($ids as $id) {
            $data = array_merge([
                $foreignKey => $parentKey,
                $relatedKey => $id
            ], $pivotData);

            $columns = implode(', ', $this->wrapColumns(array_keys($data)));
            $placeholders = implode(', ', array_fill(0, count($data), '?'));
            $sql = "INSERT INTO {$this->wrapTable($pivotTable)} ({$columns}) VALUES ({$placeholders})";

            try {
                $stmt = $connection->prepare($sql);
                $stmt->execute(array_values($data));
                $rows += $stmt->rowCount();
            } catch (\PDOException $e) {
                throw new \RuntimeException("Failed to create relationship: " . $e->getMessage());
            }
        }

        return $rows;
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
            if (!is_array($ids)) {
                $ids = [$ids];
            }

            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $sql .= " AND {$this->wrapColumn($relatedKey)} IN ({$placeholders})";
            $params = array_merge($params, $ids);
        }

        try {
            $stmt = $connection->prepare($sql);
            $stmt->execute($params);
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

        foreach ($ids as $id => $pivotData) {
            if (!in_array($id, $currentIds)) {
                $this->link([$id], $pivotData);
                $changes['attached'][$id] = $pivotData;
            } elseif (!empty($pivotData)) {
                $this->updatePivot($id, $pivotData, $pivotTable, $foreignKey, $relatedKey, $parentKey);
                $changes['updated'][$id] = $pivotData;
            }
        }

        return $changes;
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
            if ($value instanceof \DateTimeInterface) {
                $params[] = $value->format('Y-m-d H:i:s') . ($value->format('u') !== '000000'
                    ? '.' . $value->format('u')
                    : '');
            } else {
                $params[] = $value;
            }
        }

        $params[] = $parentKey;
        $params[] = $id;

        $sql = "UPDATE {$this->wrapTable($pivotTable)} SET " . implode(', ', $sets) .
            " WHERE {$this->wrapColumn($foreignKey)} = ? AND {$this->wrapColumn($relatedKey)} = ?";

        $stmt = $connection->prepare($sql);
        $stmt->execute($params);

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
        foreach ($this->eagerLoad as $relation => $constraint) {
            // Check if this is a count relation
            if (str_starts_with($relation, 'count:')) {
                $actualRelation = substr($relation, 6);
                $this->loadRelationCount($collection, $actualRelation, $constraint);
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
     * Load a relationship onto the model(s)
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

        // Convert single model to collection
        $models = $this instanceof Collection
            ? $this
            : new Collection($this->modelClass, [$this]);

        foreach ($relations as $key => $value) {
            $relation = is_string($key) ? $key : $value;
            $constraint = $this->isCallback($value) ? $value : $callback;

            if (str_contains($relation, '.')) {
                $this->loadNestedRelations($models, $relation, $constraint);
            } else {
                $this->loadRelation($models, $relation, $constraint);
            }
        }

        return $this;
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

        if (is_array($id)) {
            return $this->whereIn($key, $id)->get();
        }

        return $this->where($key, $id)->first();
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
        $ids = is_array($ids[0]) ? $ids[0] : $ids;

        if (empty($ids)) {
            return 0;
        }

        $model = $this->getModel();
        $primaryKey = $this->wrapColumn($model->getKeyName());

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $bindings = $ids;

        if ($this->shouldSoftDelete()) {
            $column = $this->wrapColumn($this->getSoftDeleteColumn());
            $sets = ["{$column} = ?"];
            $now = (string) now();
            $bindings = [$now];

            if ($model->usesTimestamps()) {
                $sets[] = 'updated_at = ?';
                $bindings[] = $now;
            }

            $sql = "UPDATE {$this->wrapTable($this->table)} SET " . implode(', ', $sets)
                . " WHERE {$primaryKey} IN ({$placeholders}) AND {$column} IS NULL";
            $bindings = array_merge($bindings, $ids);
        } else {
            $sql = "DELETE FROM {$this->wrapTable($this->table)} WHERE {$primaryKey} IN ({$placeholders})";
        }

        try {
            $stmt = $this->pdo->prepare($sql);

            foreach (array_values($bindings) as $index => $value) {
                $stmt->bindValue($index + 1, $value, $this->getPdoParamType($value));
            }

            $stmt->execute();
            return $stmt->rowCount();
        } catch (PDOException $e) {
            throw new PDOException("Database error: " . $e->getMessage());
        }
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
        $models = $collection->all();
        $firstModel = $models[0] ?? null;

        if (!$firstModel || !method_exists($firstModel, $relation)) {
            return;
        }

        $firstModel->$relation();
        $relationType = $firstModel->getLastRelationType();
        $relatedModel = $firstModel->getLastRelatedModel();
        $foreignKey = $firstModel->getLastForeignKey();
        $localKey = $firstModel->getLastLocalKey();

        if ($relationType === 'bindToMany') {
            $this->loadManyToManyRelation($collection, $relation, $constraint);
            return;
        }

        $keys = array_map(fn($model) => $model->{$localKey}, $models);
        $relatedModelInstance = app($relatedModel);

        // For linkOne/bindTo relations, the foreignKey is on the related table
        // For linkMany relations, the foreignKey is also on the related table
        $query = $relatedModelInstance->query()->whereIn($foreignKey, $keys);

        // Apply constraint (which may include column selection)
        if (is_callable($constraint)) {
            $constraint($query);
        }

        // Ensure foreign key and primary key are always included
        $this->ensureRequiredKeysInSelection($query, $foreignKey, $relatedModelInstance->getKeyName());

        $results = $query->get();
        $grouped = [];

        foreach ($results as $result) {
            $grouped[$result->{$foreignKey}][] = $result;
        }

        foreach ($models as $model) {
            $key = $model->{$localKey};
            $relatedItems = $key === null ? [] : ($grouped[$key] ?? []);

            $model->setRelation(
                $relation,
                $relationType === 'linkOne' || $relationType === 'bindTo'
                    ? ($relatedItems[0] ?? null)
                    : new Collection($relatedModel, $relatedItems)
            );
        }
    }

    /**
     * Load many to many relations
     *
     * @param Collection $collection
     * @param string $relation
     * @param null $constraint
     * @return void
     */
    protected function loadManyToManyRelation(Collection $collection, string $relation, $constraint = null): void
    {
        $models = $collection->all();
        $firstModel = $models[0] ?? null;

        if (!$firstModel || !method_exists($firstModel, $relation)) {
            return;
        }

        $firstModel->$relation();
        $relatedModel = $firstModel->getLastRelatedModel();
        $foreignKey = $firstModel->getLastForeignKey();
        $relatedKey = $firstModel->getLastRelatedKey();
        $pivotTable = $firstModel->getLastPivotTable();

        $keys = array_map(fn($model) => $model->getKey(), $models);
        $relatedModelInstance = new $relatedModel();

        $pivotColumns = $this->getTableColumns($pivotTable);
        $pivotSelects = array_map(function ($column) use ($pivotTable) {
            return "{$pivotTable}.{$column} as pivot_{$column}";
        }, $pivotColumns);

        // Check if constraint specifies columns
        $hasCustomSelect = false;
        $selectedColumns = null;

        if (is_callable($constraint)) {
            $inspectQuery = $relatedModelInstance->query();
            $constraint($inspectQuery);

            if ($inspectQuery->fields !== ['*']) {
                $hasCustomSelect = true;
                $selectedColumns = array_map(function ($field) use ($relatedModelInstance) {
                    if (strpos($field, '.') === false) {
                        return "{$relatedModelInstance->getTable()}.{$field}";
                    }
                    return $field;
                }, $inspectQuery->fields);
            }
        }

        $query = $relatedModelInstance->query();

        if ($hasCustomSelect) {
            $query->select(array_merge($selectedColumns, $pivotSelects));
        } else {
            $query->select(array_merge(
                ["{$relatedModelInstance->getTable()}.*"],
                $pivotSelects
            ));
        }

        $query->join(
            $pivotTable,
            "{$pivotTable}.{$relatedKey}",
            '=',
            "{$relatedModelInstance->getTable()}.{$relatedModelInstance->getKeyName()}"
        )->whereIn("{$pivotTable}.{$foreignKey}", $keys);

        // Apply non-select conditions from the already-executed inspectQuery
        if (is_callable($constraint)) {
            foreach ($inspectQuery->conditions as $condition) {
                // Skip the whereIn we added for keys
                $query->conditions[] = $condition;
            }
            foreach ($inspectQuery->orderBy as $order) {
                $query->orderBy[] = $order;
            }
            if ($inspectQuery->limit !== null) {
                $query->limit($inspectQuery->limit);
            }
        }

        $results = $query->get();
        $grouped = [];

        foreach ($results as $result) {
            $pivot = [];
            foreach ($pivotColumns as $column) {
                $pivot[$column] = $result["pivot_{$column}"];
                unset($result["pivot_{$column}"]);
            }
            $result->pivot = (object) $pivot;
            $grouped[$pivot[$foreignKey]][] = $result;
        }

        foreach ($models as $model) {
            $key = $model->getKey();
            $model->setRelation(
                $relation,
                new Collection($relatedModel, $grouped[$key] ?? [])
            );
        }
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
        if (is_string($relations)) {
            $this->eagerLoad["count:{$relations}"] = $callback;
            return $this;
        }

        if (is_array($relations)) {
            foreach ($relations as $key => $value) {
                if ($this->isCallback($value)) {
                    $this->eagerLoad["count:{$key}"] = $value;
                } else {
                    $this->eagerLoad["count:{$value}"] = null;
                }
            }
        }

        return $this;
    }

    /**
     * Load the count of a relationship for a collection of models
     *
     * @param Collection $collection
     * @param string $relation
     * @param callable|null $constraint
     * @return void
     */
    protected function loadRelationCount(Collection $collection, string $relation, ?callable $constraint = null): void
    {
        if (str_contains($relation, '.')) {
            $this->loadNestedRelationCount($collection, $relation, $constraint);
            return;
        }

        $models = $collection->all();
        $firstModel = $models[0] ?? null;

        if (!$firstModel || !method_exists($firstModel, $relation)) {
            return;
        }

        // Initialize the relationship to get metadata
        $firstModel->$relation();
        $relationType = $firstModel->getLastRelationType();
        $relatedModel = $firstModel->getLastRelatedModel();
        $foreignKey = $firstModel->getLastForeignKey();
        $localKey = $relationType === "bindToMany"
            ? $firstModel->getKeyName()
            : $firstModel->getLastLocalKey();

        // Collect all local keys
        $localKeys = array_map(fn($model) => $model->{$localKey}, $models);

        if ($relationType === 'bindToMany') {
            // Handle many-to-many count
            $this->loadManyToManyCount($collection, $relation, $constraint, $localKeys);
            return;
        }

        // Handle one-to-many or one-to-one count
        $relatedModelInstance = app($relatedModel);
        $query = $relatedModelInstance->query()
            ->select([$foreignKey, 'COUNT(*) as aggregate'])
            ->whereIn($foreignKey, $localKeys)
            ->groupBy($foreignKey);

        if (is_callable($constraint)) {
            $constraint($query);
        }

        $results = $query->get();
        $counts = [];

        foreach ($results as $result) {
            $counts[$result->{$foreignKey}] = (int) $result->aggregate;
        }

        // Set the count on each model
        $countAttribute = $relation . '_count';
        foreach ($models as $model) {
            $key = $model->{$localKey};
            $model->{$countAttribute} = $key === null ? 0 : ($counts[$key] ?? 0);
        }
    }

    /**
     * Load many-to-many relationship count
     *
     * @param Collection $collection
     * @param string $relation
     * @param callable|null $constraint
     * @param array $localKeys
     * @return void
     */
    protected function loadManyToManyCount(Collection $collection, string $relation, ?callable $constraint, array $localKeys): void
    {
        $models = $collection->all();
        $firstModel = $models[0] ?? null;

        if (!$firstModel) {
            return;
        }

        $firstModel->$relation();
        $relatedModel = $firstModel->getLastRelatedModel();
        $foreignKey = $firstModel->getLastForeignKey();
        $relatedKey = $firstModel->getLastRelatedKey();
        $pivotTable = $firstModel->getLastPivotTable();

        $relatedModelInstance = new $relatedModel();
        $relatedTable = $relatedModelInstance->getTable();

        $query = $relatedModelInstance->query()
            ->select(["{$pivotTable}.{$foreignKey}", 'COUNT(*) as aggregate'])
            ->join(
                $pivotTable,
                "{$pivotTable}.{$relatedKey}",
                '=',
                "{$relatedTable}.{$relatedModelInstance->getKeyName()}"
            )
            ->whereIn("{$pivotTable}.{$foreignKey}", $localKeys)
            ->groupBy("{$pivotTable}.{$foreignKey}");

        if (is_callable($constraint)) {
            $constraint($query);
        }

        $results = $query->get();
        $counts = [];

        foreach ($results as $result) {
            $counts[$result->{$foreignKey}] = (int) $result->aggregate;
        }

        // Set the count on each model
        $countAttribute = $relation . '_count';
        foreach ($models as $model) {
            $key = $model->getKey();
            $model->{$countAttribute} = $counts[$key] ?? 0;
        }
    }

    /**
     * Load nested relationship count (e.g., 'comments.reply_count')
     *
     * @param Collection $collection
     * @param string $nestedRelation
     * @param callable|null $constraint
     * @return void
     */
    protected function loadNestedRelationCount(Collection $collection, string $nestedRelation, ?callable $constraint = null): void
    {
        [$allRelatedModels, $relatedModelClass, $nestedPath] = $this->collectNestedRelatedModels($collection, $nestedRelation);

        // Load counts on the nested relation
        if (!empty($allRelatedModels) && $relatedModelClass) {
            $relatedCollection = new Collection($relatedModelClass, $allRelatedModels);
            $this->loadRelationCount($relatedCollection, $nestedPath, $constraint);
        }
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
     * Load one-to-one relationships
     *
     * @param array $models
     * @param string $relation
     * @param string $relatedModel
     * @param string $foreignKey
     * @param string $localKey
     * @return void
     */
    protected function loadOneToOne(array $models, string $relation, string $relatedModel, string $foreignKey, string $localKey): void
    {
        $localKeys = array_map(fn($model) => $model->$localKey, $models);
        $relatedModels = $relatedModel::query()
            ->whereIn($foreignKey, $localKeys)
            ->get()
            ->keyBy($foreignKey);

        foreach ($models as $model) {
            $key = $model->$localKey;
            if (isset($relatedModels[$key])) {
                $model->setRelation($relation, $relatedModels[$key]);
            }
        }
    }

    /**
     * Load one-to-many relationships
     *
     * @param array $models
     * @param string $relation
     * @param string $relatedModel
     * @param string $foreignKey
     * @param string $localKey
     * @return void
     */
    protected function loadOneToMany(array $models, string $relation, string $relatedModel, string $foreignKey, string $localKey): void
    {
        $localKeys = array_map(fn($model) => $model->$localKey, $models);
        $relatedModels = $relatedModel::query()
            ->whereIn($foreignKey, $localKeys)
            ->get()
            ->getItemsGroupedBy($foreignKey);

        foreach ($models as $model) {
            $key = $model->$localKey;
            if (isset($relatedModels[$key])) {
                $model->setRelation($relation, new Collection($relatedModel, $relatedModels[$key]));
            }
        }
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
     * Bind values from nested queries
     *
     * @param PDOStatement $stmt
     * @param self $nestedQuery
     * @param int $index
     * @return void
     */
    protected function bindNestedValues(PDOStatement $stmt, self $nestedQuery, int &$index): void
    {
        foreach ($nestedQuery->conditions as $nestedCondition) {
            if (isset($nestedCondition['type']) && $nestedCondition['type'] === 'NESTED') {
                $this->bindNestedValues($stmt, $nestedCondition['query'], $index);
                continue;
            }

            // Bind regular nested conditions
            if (!isset($nestedCondition['type'])) {
                if (in_array($nestedCondition[2], ['BETWEEN', 'NOT BETWEEN'])) {
                    $stmt->bindValue($index++, $nestedCondition[3], $this->getPdoParamType($nestedCondition[3]));
                    $stmt->bindValue($index++, $nestedCondition[4], $this->getPdoParamType($nestedCondition[4]));
                } elseif (in_array($nestedCondition[2], ['IN', 'NOT IN'])) {
                    foreach ($nestedCondition[3] as $value) {
                        $stmt->bindValue($index++, $value, $this->getPdoParamType($value));
                    }
                } elseif (!in_array($nestedCondition[2], ['IS NULL', 'IS NOT NULL'])) {
                    $stmt->bindValue($index++, $nestedCondition[3], $this->getPdoParamType($nestedCondition[3]));
                }
            }
        }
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
            $attributes['updated_at'] = now();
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

            // Bind parameters if provided
            if (!empty($bindings)) {
                $index = 1;
                foreach ($bindings as $value) {
                    $stmt->bindValue($index++, $value, $this->getPdoParamType($value));
                }
            }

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
        if (empty($searchTerm)) {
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
            $timestamp = strtotime($item->$timestampColumn);
            $item->age = ($now - $timestamp) / $divisor;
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
