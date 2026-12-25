<?php

namespace Phaseolies\Database\Entity\Query;

use PDOStatement;
use PDOException;
use PDO;
use Phaseolies\Support\Collection;

abstract class BaseBuilder
{
    use InteractsWithTimeframe;
    use Grammar;
    use InteractsWithAggregateFucntion;
    use InteractsWithConditionBinding;
    use InteractsWithCursorPagination;
    use InteractsWithRowLocks;

    /**
     * Holds the PDO instance for database connectivity.
     *
     * @var PDO
     */
    protected PDO $pdo;

    /**
     * The name of the database table to query.
     *
     * @var string
     */
    protected string $table;

    /**
     * The fields to select in the query. Defaults to ['*'] which selects all columns.
     *
     * @var array
     */
    protected array $fields = ['*'];

    /**
     * The conditions (WHERE clauses) to apply to the query.
     *
     * @var array
     */
    protected array $conditions = [];

    /**
     * The ORDER BY clauses to sort the query results.
     *
     * @var array
     */
    protected array $orderBy = [];

    /**
     * The GROUP BY clauses to group the query results.
     *
     * @var array
     */
    protected array $groupBy = [];

    /**
     * The maximum number of records to return. Null means no limit.
     *
     * @var int|null
     */
    protected ?int $limit = null;

    /**
     * The number of records to skip before starting to return records. Null means no offset.
     *
     * @var int|null
     */
    protected ?int $offset = null;

    /**
     * The join clauses for the query.
     *
     * @var array
     */
    protected array $joins = [];

    /**
     * Set the fields to select.
     *
     * @param array|string ...$fields
     * @return static
     */
    public function select(array|string ...$fields): self
    {
        $fields = count($fields) === 1 && is_array($fields[0])
            ? $fields[0]
            : $fields;

<<<<<<< HEAD
        $this->fields = $fields;
=======
        $this->fields = array_map(function ($field) {
            if (is_string($field) && strpos($field, '(') !== false) {
                return $field;
            }
            return $field;
        }, $fields);
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289

        return $this;
    }

    /**
     * Add a WHERE condition.
     *
     * @param string|callable $field
     * @param mixed $operator
     * @param mixed $value
     * @return static
     */
    public function where($field, $operator = null, $value = null): self
    {
        if ($this->isCallback($field)) {
            return $this->whereNested($field, 'AND');
        }

        $this->assertValidIdentifier($field);

        if (func_num_args() === 2) {
            $value = $operator;
            $operator = '=';
        }

<<<<<<< HEAD
        if ($value === null && ($not = $this->nullComparison($operator)) !== null) {
            return $this->whereNull($field, 'AND', $not);
=======
        if ($value === null) {
            if ($operator === '=') {
                return $this->whereNull($field);
            } elseif ($operator === '!=') {
                return $this->whereNotNull($field);
            }
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
        }

        $this->conditions[] = ['AND', $field, $operator, $value];

        return $this;
    }

    /**
<<<<<<< HEAD
     * Whether comparing with null means "is not null" (true) or "is null" (false)
     *
     * @param mixed $operator
     * @return bool|null
     */
    protected function nullComparison(mixed $operator): ?bool
    {
        $operator = is_string($operator) ? strtoupper(preg_replace('/\s+/', ' ', trim($operator)) ?? '') : null;

        return match ($operator) {
            '=', 'IS' => false,
            '!=', '<>', 'IS NOT' => true,
            default => null,
        };
    }

    /**
=======
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
     * Add an OR WHERE condition to the query.
     *
     * @param string|callable $field
     * @param mixed $operator
     * @param mixed $value
     * @return static
     */
    public function orWhere($field, $operator = null, $value = null): self
    {
        if ($this->isCallback($field)) {
            return $this->whereNested($field, 'OR');
        }

        $this->assertValidIdentifier($field);

        if (func_num_args() === 2) {
            $value = $operator;
            $operator = '=';
        }

<<<<<<< HEAD
        if ($value === null && ($not = $this->nullComparison($operator)) !== null) {
            return $this->whereNull($field, 'OR', $not);
=======
        if ($value === null) {
            if ($operator === '=') {
                return $this->whereNull($field, 'OR');
            } elseif ($operator === '!=') {
                return $this->whereNull($field, 'OR', true);
            }
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
        }

        $this->conditions[] = ['OR', $field, $operator, $value];

        return $this;
    }

    /**
     * Create the builder that collects the conditions of a nested group
     *
     * @return static
     */
    protected function newNestedQuery(): static
    {
        return (clone $this)->reset();
    }

    /**
     * Add a nested WHERE condition.
     *
     * @param callable $callback
     * @param string $boolean
     * @return static
     */
    public function whereNested(callable $callback, string $boolean = 'AND'): self
    {
        $nestedQuery = $this->newNestedQuery();

        $callback($nestedQuery);

        if (!empty($nestedQuery->conditions)) {
            $this->conditions[] = [
                'type' => 'NESTED',
                'query' => $nestedQuery,
                'boolean' => $boolean
            ];
        }

        return $this;
    }

    /**
<<<<<<< HEAD
     * Group the conditions set so far, so that the next one applies to all of them
     *
     * @return static
     */
    protected function groupConditions(): static
    {
        $grouping = [];
        $conditions = [];
        $hasOr = false;

        foreach ($this->conditions as $condition) {
            if (($condition['type'] ?? null) === 'RAW_GROUP_BY') {
                $grouping[] = $condition;
                continue;
            }

            $hasOr = $hasOr
                || strtoupper($condition['boolean'] ?? $condition[0] ?? 'AND') === 'OR'
                || preg_match('/\bor\b/i', $condition['sql'] ?? '') === 1;

            $conditions[] = $condition;
        }

        if ($hasOr) {
            $nested = $this->newNestedQuery();
            $nested->conditions = $conditions;

            $this->conditions = [
                ...$grouping,
                ['type' => 'NESTED', 'query' => $nested, 'boolean' => 'AND'],
            ];
        }

        return $this;
    }

    /**
     * Remove the grouping from the query, along with its bindings
     *
     * @return static
     */
    protected function withoutGrouping(): static
    {
        $this->groupBy = [];
        $this->conditions = array_values(array_filter(
            $this->conditions,
            fn($condition) => ($condition['type'] ?? null) !== 'RAW_GROUP_BY'
        ));

        return $this;
    }

    /**
=======
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
     * Add an ORDER BY clause.
     *
     * @param string $field
     * @param string $direction
     * @return static
     */
    public function orderBy(string $field, string $direction = 'ASC'): self
    {
        $this->assertValidIdentifier($field);

        $direction = strtoupper($direction);
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            throw new \InvalidArgumentException(
                "Invalid sort direction \"{$direction}\". Use \"ASC\" or \"DESC\"."
            );
        }

        $this->orderBy[] = [$field, $direction];
        return $this;
    }

    /**
     * Add a GROUP BY clause.
     *
     * @param string $field
     * @return static
     */
    public function groupBy(string $field): self
    {
        $this->assertValidIdentifier($field);

        $this->groupBy[] = $field;
        return $this;
    }

    /**
     * Set the LIMIT clause.
     *
     * @param int $limit
     * @return static
     */
    public function limit(int $limit): self
    {
        $this->limit = $limit;
        return $this;
    }

    /**
     * Set the OFFSET clause.
     *
     * @param int $offset
     * @return static
     */
    public function offset(int $offset): self
    {
        $this->offset = $offset;
        return $this;
    }

    /**
     * Generate the SQL query string.
     *
     * @return string
     */
    public function toSql(): string
    {
        $sql = 'SELECT ';

        if (!empty($this->groupBy)) {
<<<<<<< HEAD
            $sql .= implode(', ', $this->compileGroupedFields());
=======
            $fields = $this->fields;
            $groupedFields = $this->groupBy;
            $nonGroupedFields = array_diff($fields, $groupedFields);

            if (in_array('*', $fields)) {
                $fields = $this->getTableColumns();
                $nonGroupedFields = array_diff($fields, $groupedFields);
            }

            if (!empty($nonGroupedFields)) {
                $processedFields = [];
                foreach ($fields as $field) {
                    if (in_array($field, $groupedFields)) {
                        $processedFields[] = $this->wrapColumn($field);
                    } elseif (strpos($field, '(') !== false) {
                        $processedFields[] = $this->wrapColumn($field);
                    } else {
                        $wrapped = $this->wrapColumn($field);
                        $processedFields[] = "MAX($wrapped) AS $wrapped";
                    }
                }
                $sql .= implode(', ', $processedFields);
            } else {
                $sql .= implode(', ', $this->wrapColumns($fields));
            }
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
        } else {
            $sql .= implode(', ', $this->wrapColumns($this->fields));
        }

        $sql .= ' FROM ' . $this->wrapTable($this->table);

<<<<<<< HEAD
        $sql .= $this->compileJoins();
=======
        foreach ($this->joins as $join) {
            $sql .= ' ' . strtoupper($join['type']) . ' JOIN ' . $this->wrapTable($join['table']) .
                ' ON ' . $this->wrapColumn($join['first']) . ' ' . $join['operator'] . ' ' . $this->wrapColumn($join['second']);
        }
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289

        [$whereSql, $bindings] = $this->buildWhereClause();
        if ($whereSql) {
            $sql .= ' WHERE ' . $whereSql;
        }

        if (!empty($this->groupBy)) {
            $sql .= ' GROUP BY ' . implode(', ', $this->wrapColumns($this->groupBy));
        }

        if (!empty($this->orderBy)) {
<<<<<<< HEAD
            $sql .= $this->compileOrderBy();
=======
            $orderByStrings = array_map(function ($o) {
                if (isset($o['type']) && $o['type'] === 'RAW_ORDER_BY') {
                    return $o['expression'];
                }
                return $this->wrapColumn($o[0]) . ' ' . $o[1];
            }, $this->orderBy);

            $sql .= ' ORDER BY ' . implode(', ', $orderByStrings);
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
        }

        if ($this->limit !== null) {
            $sql .= ' LIMIT ' . $this->limit;
<<<<<<< HEAD
        } elseif ($this->offset !== null) {
            $sql .= match ($this->getDriver()) {
                'pgsql' => '',
                'sqlite' => ' LIMIT -1',
                default => ' LIMIT 18446744073709551615',
            };
=======
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
        }

        if ($this->offset !== null) {
            $sql .= ' OFFSET ' . $this->offset;
        }

        return $sql . $this->compileLock();
    }

    /**
<<<<<<< HEAD
     * Compile the JOIN clauses
     *
     * @return string
     */
    protected function compileJoins(): string
    {
        $sql = '';

        foreach ($this->joins as $join) {
            $sql .= ' ' . strtoupper($join['type']) . ' JOIN ' . $this->wrapTable($join['table']) .
                ' ON ' . $this->wrapColumn($join['first']) . ' ' . $join['operator'] . ' ' . $this->wrapColumn($join['second']);
        }

        return $sql;
    }

    /**
     * Compile the ORDER BY clause
     *
     * @return string
     */
    protected function compileOrderBy(): string
    {
        if (empty($this->orderBy)) {
            return '';
        }

        return ' ORDER BY ' . implode(', ', array_map(
            fn($order) => ($order['type'] ?? null) === 'RAW_ORDER_BY'
                ? $order['expression']
                : $this->wrapColumn($order[0]) . ' ' . $order[1],
            $this->orderBy
        ));
    }

    /**
     * Compile the selected fields of a grouped query
     *
     * @return array<int, string>
     */
    private function compileGroupedFields(): array
    {
        $compiled = [];
        $types = [];

        foreach ($this->expandWildcards() as $field) {
            [$expression, $alias] = $this->splitAlias($field);

            if (
                str_contains($field, '(')
                || $this->isGroupedBy($expression)
                || ($alias !== null && in_array($alias, $this->groupBy, true))
            ) {
                $compiled[] = $this->wrapColumn($field);
                continue;
            }

            $segments = explode('.', $expression);
            $column = array_pop($segments);
            $wrapped = $this->wrapColumn($expression);
            $type = null;

            if ($this->getDriver() === 'pgsql') {
                $table = $this->tableNamed(implode('.', $segments));
                $types[$table] ??= $this->columnTypesWithoutMax($table);
                $type = $types[$table][$column] ?? null;
            }

            $value = match ($type) {
                null => "MAX({$wrapped})",
                'boolean' => "BOOL_OR({$wrapped})",
                default => "(ARRAY_AGG({$wrapped}))[1]",
            };

            $compiled[] = $value . ' AS ' . $this->wrapColumn($alias ?? $column);
        }

        return $compiled;
    }

    /**
     * Get the selected fields with every "*" replaced by the columns it stands for
     *
     * @return array<int, string>
     */
    private function expandWildcards(): array
    {
        $fields = [];

        foreach ($this->fields as $field) {
            $field = (string) $field;

            if ($field === '*') {
                $prefix = $this->joins === [] ? '' : $this->tableReference() . '.';
                $table = $this->table;
            } elseif (preg_match('/^(\w+(?:\.\w+)?)\.\*$/', $field, $matches)) {
                $prefix = $matches[1] . '.';
                $table = $this->tableNamed($matches[1]);
            } else {
                $fields[] = $field;
                continue;
            }

            foreach ($this->getTableColumns($table) as $column) {
                $fields[] = $prefix . $column;
            }
        }

        return $fields;
    }

    /**
     * Get the table that a name in this query refers to
     *
     * @param string $reference
     * @return string
     */
    private function tableNamed(string $reference): string
    {
        foreach ($this->joins as $join) {
            if ($this->referenceOf($join['table']) === $reference) {
                return $join['table'];
            }
        }

        return $this->table;
    }

    /**
     * Split a selected field into its expression and alias
     *
     * @param string $field
     * @return array{0: string, 1: string|null}
     */
    private function splitAlias(string $field): array
    {
        return preg_match('/^(.+?)\s+as\s+[`"]?(\w+)[`"]?$/is', trim($field), $matches)
            ? [$matches[1], $matches[2]]
            : [$field, null];
    }

    /**
     * Whether the query is grouped by a column, however it is qualified
     *
     * @param string $column
     * @return bool
     */
    private function isGroupedBy(string $column): bool
    {
        $prefix = $this->tableReference() . '.';
        $plain = fn(string $name) => str_starts_with($name, $prefix) ? substr($name, strlen($prefix)) : $name;

        return in_array($plain($column), array_map($plain, $this->groupBy), true);
    }

    /**
     * Get the PostgreSQL columns of a table whose type has no MAX(), with their type
     *
     * @param string $table
     * @return array<string, string>
     */
    private function columnTypesWithoutMax(string $table): array
    {
        $literal = str_replace("'", "''", $this->wrapTable($this->baseTable($table)));

        return $this->pdo->query(
            "SELECT attname, atttypid::regtype::text FROM pg_attribute WHERE attrelid = to_regclass('{$literal}')"
            . " AND attnum > 0 AND NOT attisdropped AND atttypid IN ('boolean'::regtype, 'uuid'::regtype,"
            . " 'json'::regtype, 'jsonb'::regtype, 'bytea'::regtype)"
        )->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /**
=======
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
     * Get the list of columns for the table.
     *
     * @return array
     */
    protected function getTableColumns(?string $table = null): array
    {
<<<<<<< HEAD
        $sql = $this->getTableColumnsSql($this->baseTable($table ?? $this->table));
=======
        $tableName = $table ?? $this->table;
        $sql = $this->getTableColumnsSql($tableName);
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289

        $stmt = $this->pdo->query($sql);
        $result = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return $this->processTableColumnsResult($result);
    }

    /**
     * Conditionally add clauses to the query
     *
     * @param mixed $value
     * @param callable $callback
     * @param callable|null $default
     * @return static
     */
    public function if($value, callable $callback, ?callable $default = null): self
    {
        $payload = $this->isCallback($value) ? $value() : $value;

        if ($payload === true || $this->hasValue($payload)) {
            $callback($this);
        } elseif ($default !== null) {
            $default($this);
        }

        return $this;
    }

    /**
     * Check if a value should be considered as having a value
     *
     * @param mixed $value
     * @return bool
     */
    protected function hasValue($value): bool
    {
        if (is_bool($value)) {
            return $value === true;
        }

        if (is_numeric($value)) {
            return $value != 0;
        }

        if (is_string($value)) {
            return trim($value) !== '';
        }

        if (is_array($value)) {
            return !empty($value);
        }

        return $value !== null;
    }

    /**
     * Insert multiple records into the database in a single query
     *
     * @param array $rows
     * @return int
     * @throws PDOException
     */
    public function insertMany(array $rows, int $chunkSize = 100): int
    {
        if (empty($rows)) {
            return 0;
        }

        $columns = $this->validateInsertManyRows($rows, $chunkSize);
        $columnsStr = implode(', ', $this->wrapColumns($columns));
        $rowPlaceholder = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';

        $chunks = array_chunk($rows, $chunkSize);

        $ownsTransaction = false;
        if (count($chunks) > 1 && !$this->pdo->inTransaction()) {
            $ownsTransaction = $this->pdo->beginTransaction();
        }

        $totalAffected = 0;

        try {
            foreach ($chunks as $chunk) {
                $sql = "INSERT INTO {$this->wrapTable($this->table)} ({$columnsStr}) VALUES "
                    . implode(', ', array_fill(0, count($chunk), $rowPlaceholder));

                $stmt = $this->pdo->prepare($sql);
                $index = 1;
                foreach ($chunk as $row) {
                    foreach ($columns as $column) {
<<<<<<< HEAD
                        $this->bindValueAt($stmt, $index++, $row[$column]);
=======
                        $stmt->bindValue($index++, $row[$column], $this->getPdoParamType($row[$column]));
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
                    }
                }
                $stmt->execute();
                $totalAffected += $stmt->rowCount();
            }

            if ($ownsTransaction) {
                $this->pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownsTransaction) {
                try {
                    $this->pdo->rollBack();
                } catch (PDOException) {
                }
            }

            if ($e instanceof PDOException) {
                throw new PDOException("Database error: " . $e->getMessage());
            }

            throw $e;
        }

        return $totalAffected;
    }

    /**
     * Execute the query and yield one row at a time.
     *
     * @return \Generator<array>
     * @throws PDOException
     */
    protected function fetchRows(): \Generator
    {
        $stmt = null;

        try {
            $stmt = $this->pdo->prepare($this->toSql());
            $this->bindValues($stmt);
            $stmt->execute();

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                yield $row;
            }
        } finally {
            if ($stmt instanceof PDOStatement) {
                $stmt->closeCursor();
            }
        }
    }

    /**
     * Execute the query for its first row, leaving the query unchanged.
     *
     * @return array|null
     * @throws PDOException
     */
    protected function fetchFirstRow(): ?array
    {
        $query = (clone $this)->limit(1);

        try {
            $stmt = $query->pdo->prepare($query->toSql());
            $query->bindValues($stmt);
            $stmt->execute();

            return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (PDOException $e) {
            throw new PDOException("Database error: " . $e->getMessage());
        }
    }

    /**
     * Get the copy of the query that an aggregate runs on
     *
     * @return static
     */
    protected function newAggregateQuery(): static
    {
        return clone $this;
    }

    /**
     * Execute the query and return the results.
     *
     * @return Collection
     */
    abstract public function get(): Collection;

    /**
     * Execute the query and return the first result.
     *
     * @return mixed
     * @throws PDOException
     */
    abstract public function first();

    /**
     * Add a join clause to the query.
     *
     * @param string $table
     * @param string $first
     * @param string $operator
     * @param string $second
     * @param string $type
     * @return static
     */
    public function join(string $table, string $first, string $operator, string $second, string $type = 'inner'): self
    {
        $this->assertValidTable($table);
        $this->assertValidIdentifier($first);
        $this->assertValidIdentifier($second);
        $operator = $this->normalizeOperator($operator, self::JOIN_OPERATORS, 'join');
        $type = $this->normalizeOperator($type, self::JOIN_TYPES, 'join type');

        $this->joins[] = [
            'table' => $table,
            'first' => $first,
            'operator' => $operator,
            'second' => $second,
            'type' => $type
        ];
        return $this;
    }

    /**
     * Add a WHERE IN condition
     *
     * @param string $field
     * @param array $values
     * @return static
     */
    public function whereIn(string $field, array $values): self
    {
        return $this->addInCondition('AND', $field, $values, 'IN');
    }

    /**
     * Add a OR WHERE IN condition
     *
     * @param string $field
     * @param array $values
     * @return static
     */
    public function orWhereIn(string $field, array $values): self
    {
        return $this->addInCondition('OR', $field, $values, 'IN');
    }

    /**
     * Add a WHERE NOT IN condition
     *
     * @param string $field
     * @param array $values
     * @return static
     */
    public function whereNotIn(string $field, array $values): self
    {
        return $this->addInCondition('AND', $field, $values, 'NOT IN');
    }

    /**
     * Add a OR WHERE NOT IN condition
     *
     * @param string $field
     * @param array $values
     * @return static
     */
    public function orWhereNotIn(string $field, array $values): self
    {
        return $this->addInCondition('OR', $field, $values, 'NOT IN');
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
        $query = $this->newAggregateQuery();
        $query->orderBy = [];
        $query->limit = null;
        $query->offset = null;
<<<<<<< HEAD
        $query->lockBeforeAggregate();
=======
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289

        if (empty($query->groupBy)) {
            $column = $column === '*' ? '*' : $this->quoteIdentifier($column);
            $result = $query->select(["COUNT($column) as aggregate"])->first();

            return (int) ($result->aggregate ?? 0);
        }

<<<<<<< HEAD
        $query->fields = $query->fieldsBehindGroupedAliases() ?: ['COUNT(*)'];
=======
        $query->fields = ['COUNT(*)'];
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289

        try {
            $stmt = $query->pdo->prepare("SELECT COUNT(*) as aggregate FROM ({$query->toSql()}) as count_subquery");
            $query->bindValues($stmt);
            $stmt->execute();
            $result = $stmt->fetch(PDO::FETCH_ASSOC);

            return (int) ($result['aggregate'] ?? 0);
        } catch (PDOException $e) {
            throw new PDOException("Database error: " . $e->getMessage());
        }
    }

    /**
<<<<<<< HEAD
     * Get the selected fields whose alias the query is grouped by
     *
     * @return array<int, string>
     */
    private function fieldsBehindGroupedAliases(): array
    {
        preg_match_all('/\w+/', implode(' ', $this->groupBy), $words);

        $names = array_diff($words[0], ['']);

        return $names === [] ? [] : array_values(array_filter(
            $this->fields,
            fn($field) => preg_match('/\bas\s+[`"]?(?:' . implode('|', $names) . ')\b/i', (string) $field) === 1
        ));
    }

    /**
     * Lock the matched rows first, since PostgreSQL cannot lock and aggregate in one query
     *
     * @return void
     * @throws PDOException
     */
    protected function lockBeforeAggregate(): void
    {
        if ($this->lock === null || $this->getDriver() !== 'pgsql') {
            return;
        }

        $rows = (clone $this)->withoutGrouping();
        $rows->fields = ['1'];
        $rows->orderBy = [];

        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM ({$rows->toSql()}) AS locked_rows");
        $rows->bindValues($stmt);
        $stmt->execute();

        $this->lock = null;
    }

    /**
=======
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
     * Add a raw select expression to the query.
     *
     * @param string $expression
     * @param array $bindings
     * @return static
     */
    public function selectRaw(string $expression, array $bindings = []): self
    {
        if ($this->fields === ['*']) {
            $this->fields = [];
        }

        $this->fields[] = $this->interpolateRawBindings($expression, $bindings);

        return $this;
    }

    /**
     * Add a raw GROUP BY clause to the query.
     *
     * @param string $sql
     * @param array $bindings
     * @return static
     */
    public function groupByRaw(string $sql, array $bindings = []): self
    {
        $this->groupBy[] = $sql;

        if (!empty($bindings)) {
            $this->conditions[] = [
                'type' => 'RAW_GROUP_BY',
                'expression' => $sql,
                'bindings' => $bindings
            ];
        }

        return $this;
    }

    /**
     * Add a raw ORDER BY clause to the query.
     *
     * @param string $sql
     * @param array $bindings
     * @return static
     */
    public function orderByRaw(string $sql, array $bindings = []): self
    {
        $this->orderBy[] = [
            'type' => 'RAW_ORDER_BY',
            'expression' => $sql,
            'bindings' => $bindings
        ];

        return $this;
    }

    /**
     * Add a raw WHERE clause to the query with optional bindings.
     *
     * @param string $sql
     * @param array $bindings
     * @param string $boolean
     * @return static
     */
    public function whereRaw(string $sql, array $bindings = [], string $boolean = 'AND'): self
    {
        $this->conditions[] = [
            'type' => 'RAW_WHERE',
            'sql' => $sql,
            'bindings' => $bindings,
            'boolean' => $boolean
        ];

        return $this;
    }

    /**
     * Get the records as per desc order
     *
     * @param string $column
     * @return static
     */
    public function newest(string $column = 'id'): self
    {
        return $this->orderBy($column, 'DESC');
    }

    /**
     * Get the records as per asc order
     *
     * @param string $column
     * @return static
     */
    public function oldest(string $column = 'id'): self
    {
        return $this->orderBy($column, 'ASC');
    }

    /**
     * Check if any records exist for the current query.
     *
     * @return bool
     * @throws PDOException
     */
    public function exists(): bool
    {
        $query = (clone $this)->limit(1);

        try {
            $stmt = $query->pdo->prepare($query->toSql());
            $query->bindValues($stmt);
            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC) !== false;
        } catch (PDOException $e) {
            throw new PDOException("Database error: " . $e->getMessage());
        }
    }

    /**
     * Paginate the results, leaving the query unchanged.
     *
     * @param int $perPage
     * @return array
     */
    protected function paginateQuery(int $perPage): array
    {
        if ($perPage <= 0) {
            $perPage = 15;
        }

        $countQuery = clone $this;
        $countQuery->lock = null;

        return $this->buildPagination(
            $perPage,
            $countQuery->count(),
            fn(int $offset) => (clone $this)->limit($perPage)->offset($offset)->get()->all()
        );
    }

    /**
     * Bind values to the prepared statement.
     *
     * @param PDOStatement $stmt
     * @return void
     */
    protected function bindValues(PDOStatement $stmt): void
    {
        $this->bindAllValues($stmt);
    }

    /**
     * Insert a new record into the database.
     *
     * @param array $attributes
     * @return int|false
     */
    public function insert(array $attributes)
    {
        if (empty($attributes)) {
            throw new \InvalidArgumentException('Insert attributes must not be empty.');
        }

        foreach (array_keys($attributes) as $column) {
            $this->assertValidWriteIdentifier($column);
        }

        $columns = implode(', ', $this->wrapColumns(array_keys($attributes)));
        $values = implode(', ', array_fill(0, count($attributes), '?'));

        $sql = "INSERT INTO {$this->wrapTable($this->table)} ($columns) VALUES ($values)";
<<<<<<< HEAD
        $returning = $this->keyToReturn($attributes);

        if ($returning !== null) {
            $sql .= " RETURNING {$this->wrapColumn($returning)}";
        }
=======
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289

        try {
            $stmt = $this->pdo->prepare($sql);
            $this->bindValuesForInsertOrUpdate($stmt, $attributes);
            $stmt->execute();

<<<<<<< HEAD
            return $returning === null
                ? $this->insertedId($attributes)
                : $this->normalizeInsertedId($stmt->fetchColumn());
=======
            return $this->insertedId($attributes);
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
        } catch (PDOException $e) {
            throw new PDOException("Database error: " . $e->getMessage());
        }
    }

    /**
<<<<<<< HEAD
     * Get the column an insert reads back from the database, if any
     *
     * @param array $attributes
     * @return string|null
     */
    protected function keyToReturn(array $attributes): ?string
    {
        return null;
    }

    /**
     * Get the id that the last insert generated, or false without one
=======
     * Get the id that the last insert generated, or false without one.
     *
     * PostgreSQL raises an error when no sequence was used, and an error
     * aborts the open transaction, so the lookup runs behind a savepoint.
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
     *
     * @param array $attributes
     * @return mixed
     */
    protected function insertedId(array $attributes): mixed
    {
<<<<<<< HEAD
        if ($this->getDriver() === 'pgsql') {
            return $this->currentSequenceValue($attributes);
        }

        try {
            return $this->normalizeInsertedId($this->pdo->lastInsertId());
        } catch (PDOException) {
            return false;
        }
    }

    /**
     * Get the value that the table's own sequence gave to the row just inserted.
     *
     * @param array $attributes
     * @return mixed
     */
    private function currentSequenceValue(array $attributes): mixed
    {
        $table = $this->wrapTable($this->baseTable($this->table));
        $given = implode(', ', array_fill(0, count($attributes), '?'));

        $stmt = $this->pdo->prepare(
            "SELECT currval(sequence) FROM (
                SELECT COALESCE(
                    pg_get_serial_sequence(?, a.attname)::regclass,
                    (
                        SELECT c.oid::regclass
                        FROM pg_attrdef ad
                        JOIN pg_depend d ON d.classid = 'pg_attrdef'::regclass AND d.objid = ad.oid
                            AND d.refclassid = 'pg_class'::regclass
                        JOIN pg_class c ON c.oid = d.refobjid AND c.relkind = 'S'
                        WHERE ad.adrelid = a.attrelid AND ad.adnum = a.attnum
                        LIMIT 1
                    )
                ) AS sequence
                FROM pg_attribute a
                WHERE a.attrelid = to_regclass(?) AND a.attnum > 0 AND NOT a.attisdropped
                    AND a.attname NOT IN ({$given})
                ORDER BY a.attnum
            ) AS sequences WHERE sequence IS NOT NULL LIMIT 1"
        );

        $stmt->execute([$table, $table, ...array_map('strtolower', array_keys($attributes))]);

        return $this->normalizeInsertedId($stmt->fetchColumn() ?: ($attributes['id'] ?? false));
    }

    /**
     * Return a generated id as an integer when it is one, or false when there is none
     *
     * @param mixed $id
     * @return mixed
     */
    protected function normalizeInsertedId(mixed $id): mixed
    {
        if (!$id) {
            return false;
        }

        return is_string($id) && ctype_digit($id) ? (int) $id : $id;
=======
        $guarded = $this->getDriver() === 'pgsql' && $this->pdo->inTransaction();

        if ($guarded) {
            $this->pdo->exec('SAVEPOINT doppar_inserted_id');
        }

        try {
            $id = $this->pdo->lastInsertId();
        } catch (PDOException) {
            if ($guarded) {
                $this->pdo->exec('ROLLBACK TO SAVEPOINT doppar_inserted_id');
            }

            $id = false;
        }

        if ($guarded) {
            $this->pdo->exec('RELEASE SAVEPOINT doppar_inserted_id');
        }

        return $id ? (int) $id : false;
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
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
        if (empty($values)) {
            return 0;
        }

        $uniqueBy = (array) $uniqueBy;
        if (empty($uniqueBy)) {
            throw new \InvalidArgumentException('Unique key columns must be specified');
        }

        $columns = $this->validateUpsertRecords($values);

        foreach ($columns as $column) {
            $this->assertValidWriteIdentifier($column);
        }

        foreach ($uniqueBy as $column) {
            $this->assertValidWriteIdentifier($column);
        }

        foreach ($updateColumns ?? [] as $column) {
            $this->assertValidWriteIdentifier($column);
        }

        foreach ($updateColumns ?? [] as $column) {
            if (!in_array($column, $columns, true)) {
                throw new \InvalidArgumentException(
                    "Update column '{$column}' is not present in the upsert payload."
                );
            }
        }

<<<<<<< HEAD
        if ($this->getDriver() === 'pgsql') {
            $values = $this->mergeRepeatedRecords($values, $uniqueBy, $updateColumns);
        }

=======
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
        $quoteChar = $this->getDriver() === 'mysql' ? '`' : '"';
        $columnsStr = implode(', ', array_map(fn($col) => "{$quoteChar}{$col}{$quoteChar}", $columns));

        $placeholders = [];
        $bindings = [];

        foreach ($values as $record) {
            $rowPlaceholders = [];
            foreach ($columns as $column) {
                $rowPlaceholders[] = '?';
                $bindings[] = $record[$column] ?? null;
            }
            $placeholders[] = '(' . implode(', ', $rowPlaceholders) . ')';
        }

        $updateColumns = $updateColumns ?? array_diff($columns, $uniqueBy);

        $updateStatements = array_map(
            fn($col) => "{$quoteChar}{$col}{$quoteChar} = " . ($this->getDriver() === 'mysql'
                ? "VALUES({$quoteChar}{$col}{$quoteChar})"
                : "EXCLUDED.{$quoteChar}{$col}{$quoteChar}"),
            $updateColumns
        );

        $sql = $this->getUpsertSql(
            columnsStr: $columnsStr,
            placeholders: $placeholders,
            updateStatements: $updateStatements,
            uniqueBy: $uniqueBy,
            updateColumns: $updateColumns,
            ignoreErrors: $ignoreErrors
        );

<<<<<<< HEAD
        $guarded = $ignoreErrors && $this->getDriver() === 'pgsql' && $this->pdo->inTransaction();

        if ($guarded) {
            $this->pdo->exec('SAVEPOINT doppar_upsert');
        }

        try {
            $stmt = $this->pdo->prepare($sql);

            $this->bindValuesInOrder($stmt, $bindings);

            $stmt->execute();

            if ($guarded) {
                $this->pdo->exec('RELEASE SAVEPOINT doppar_upsert');
            }

=======
        try {
            $stmt = $this->pdo->prepare($sql);

            foreach ($bindings as $index => $value) {
                $stmt->bindValue($index + 1, $value, $this->getPdoParamType($value));
            }

            $stmt->execute();

>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
            $rowCount = $stmt->rowCount();

            if ($this->getDriver() === 'mysql' && $rowCount > count($values)) {
                return count($values);
            }

            return $rowCount;
        } catch (PDOException $e) {
<<<<<<< HEAD
            if ($guarded) {
                $this->pdo->exec('ROLLBACK TO SAVEPOINT doppar_upsert');
            }

            if ($ignoreErrors) {
                return 0;
            }

=======
            if ($ignoreErrors) {
                return 0;
            }
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
            throw new PDOException("Database error during upsert: " . $e->getMessage());
        }
    }

    /**
     * Check that every upsert record has the same columns, and return them
     *
     * @param array $values
     * @return array
     * @throws \InvalidArgumentException
     */
    protected function validateUpsertRecords(array $values): array
    {
        $columns = array_keys(reset($values));

        if (empty($columns)) {
            throw new \InvalidArgumentException('Upsert records must contain at least one column.');
        }

        foreach ($values as $record) {
            if (array_diff($columns, array_keys($record)) || array_diff(array_keys($record), $columns)) {
                throw new \InvalidArgumentException('All records must have the same columns');
            }
        }

        return $columns;
    }

    /**
<<<<<<< HEAD
     * Merge records with the same unique key, since PostgreSQL cannot upsert a row twice in one query
     *
     * @param array $records
     * @param array $uniqueBy
     * @param array|null $updateColumns
     * @return array
     */
    private function mergeRepeatedRecords(array $records, array $uniqueBy, ?array $updateColumns): array
    {
        $merged = [];

        foreach ($records as $record) {
            $key = array_map(fn($column) => $this->normalizeBinding($record[$column] ?? null), $uniqueBy);

            if (in_array(null, $key, true)) {
                $merged[] = $record;
                continue;
            }

            $key = 'key:' . implode("\0", $key);

            $merged[$key] = isset($merged[$key])
                ? array_merge($merged[$key], $updateColumns === null
                    ? $record
                    : array_intersect_key($record, array_flip($updateColumns)))
                : $record;
        }

        return array_values($merged);
    }

    /**
=======
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
     * Update records in the database.
     *
     * @param array $attributes
     * @return bool
     */
    public function update(array $attributes): bool
    {
        $this->validateUpdateAttributes($attributes);

        return $this->performUpdate($attributes);
    }

    /**
     * @param array $attributes
     * @return void
     * @throws \InvalidArgumentException
     */
    protected function validateUpdateAttributes(array $attributes): void
    {
        if (empty($attributes)) {
            throw new \InvalidArgumentException('Update attributes must not be empty.');
        }

        foreach (array_keys($attributes) as $column) {
            $this->assertValidWriteIdentifier($column);
        }
    }

    /**
     * Run an UPDATE for the given attributes against the matched rows.
     *
     * @param array $attributes
     * @return bool
     * @throws PDOException
     */
    protected function performUpdate(array $attributes): bool
    {
<<<<<<< HEAD
        $this->runUpdate($attributes);

        return true;
    }

    /**
     * Update the matched rows and get the executed statement
     *
     * @param array $attributes
     * @return PDOStatement
     * @throws PDOException
     */
    protected function runUpdate(array $attributes): PDOStatement
    {
        $set = implode(', ', array_map(fn($key) => "$key = ?", $this->wrapColumns(array_keys($attributes))));

        return $this->runWrite($set, array_values($attributes));
=======
        $setClause = implode(', ', array_map(fn($key) => "$key = ?", $this->wrapColumns(array_keys($attributes))));

        return $this->executeWrite("UPDATE {$this->wrapTable($this->table)} SET $setClause", $attributes);
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
    }

    /**
     * Delete records from the database.
     *
     * @return bool
     * @throws PDOException
     */
    public function delete(): bool
    {
<<<<<<< HEAD
        $this->runWrite();

        return true;
    }

    /**
     * Run an UPDATE, or a DELETE without a SET clause, against the rows the query matches
     *
     * @param string|null $set
     * @param array $setBindings
     * @return PDOStatement
     * @throws PDOException
     */
    protected function runWrite(?string $set = null, array $setBindings = []): PDOStatement
    {
        try {
            [$sql, $bindings] = $this->compileWrite($set, $setBindings);

            $stmt = $this->pdo->prepare($sql);
            $this->bindValuesInOrder($stmt, $bindings);
            $stmt->execute();

            return $stmt;
=======
        return $this->executeWrite("DELETE FROM {$this->wrapTable($this->table)}");
    }

    /**
     * Run an UPDATE or DELETE against the rows the query matches.
     *
     * @param string $sql
     * @param array $setBindings
     * @return bool
     * @throws PDOException
     */
    protected function executeWrite(string $sql, array $setBindings = []): bool
    {
        [$whereSql] = $this->buildWhereClause();

        if ($whereSql) {
            $sql .= ' WHERE ' . $whereSql;
        }

        try {
            $stmt = $this->pdo->prepare($sql);
            $this->bindWriteValues($stmt, $setBindings);

            return $stmt->execute();
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
        } catch (PDOException $e) {
            throw new PDOException("Database error: " . $e->getMessage());
        }
    }

    /**
<<<<<<< HEAD
     * Compile an UPDATE or DELETE that honours the joins, order, limit and offset of the query
     *
     * @param string|null $set
     * @param array $setBindings
     * @return array{0: string, 1: array}
     */
    private function compileWrite(?string $set, array $setBindings): array
    {
        $table = $this->wrapTable($this->table);
        $sql = $set === null ? "DELETE FROM {$table}" : "UPDATE {$table} SET {$set}";
        $driver = $this->getDriver();
        $limited = $this->limit !== null || $this->offset !== null;

        if ($this->joins === [] && (!$limited || ($driver === 'mysql' && $this->offset === null))) {
            [$where, $bindings] = $this->buildWhereClause();

            if ($where) {
                $sql .= " WHERE {$where}";
            }

            if ($limited) {
                $sql .= $this->compileOrderBy() . " LIMIT {$this->limit}";
                array_push($bindings, ...$this->getOrderBindings());
            }

            return [$sql, [...$setBindings, ...$bindings]];
        }

        $reference = $this->tableReference();
        $rows = (clone $this)->withoutGrouping();
        $rows->lock = null;

        if (!$limited) {
            $rows->orderBy = [];
        }

        if ($driver === 'sqlite') {
            $rows->fields = ["{$reference}.rowid"];
            $sql .= " WHERE {$this->wrapColumn("{$reference}.rowid")} IN ({$rows->toSql()})";

            return [$sql, [...$setBindings, ...$rows->getSelectBindings()]];
        }

        if ($driver === 'pgsql') {
            $rows->fields = ["{$reference}.tableoid as doppar_table", "{$reference}.ctid as doppar_row"];
            $row = $this->wrapColumn("{$reference}.ctid");
            $sql = "WITH doppar_rows AS ({$rows->toSql()}) {$sql}"
                . " WHERE {$row} = ANY(ARRAY(SELECT doppar_row FROM doppar_rows))"
                . " AND ({$this->wrapColumn("{$reference}.tableoid")}, {$row})"
                . " IN (SELECT doppar_table, doppar_row FROM doppar_rows)";

            return [$sql, [...$rows->getSelectBindings(), ...$setBindings]];
        }

        $rows->fields = [];
        $matches = [];

        foreach ($this->primaryKeyColumns() as $index => $column) {
            $rows->fields[] = "{$reference}.{$column} as doppar_key_{$index}";
            $matches[] = "{$this->wrapColumn("{$reference}.{$column}")} = doppar_rows.doppar_key_{$index}";
        }

        $join = "INNER JOIN ({$rows->toSql()}) AS doppar_rows ON " . implode(' AND ', $matches);
        $sql = $set === null
            ? "DELETE {$this->wrapTable($reference)} FROM {$table} {$join}"
            : "UPDATE {$table} {$join} SET {$set}";

        return [$sql, [...$rows->getSelectBindings(), ...$setBindings]];
    }

    /**
     * Get the columns of the table's MySQL primary key
     *
     * @return array<int, string>
     * @throws \LogicException
     */
    private function primaryKeyColumns(): array
    {
        $table = $this->baseTable($this->table);
        $keys = $this->pdo
            ->query("SHOW KEYS FROM {$this->quoteIdentifier($table)} WHERE Key_name = 'PRIMARY'")
            ->fetchAll(PDO::FETCH_ASSOC);

        if ($keys === []) {
            throw new \LogicException(
                "Cannot update or delete rows of {$table} with a join or an offset: the table has no primary key."
            );
        }

        return array_column($keys, 'Column_name');
    }

    /**
     * Run a callback in a transaction, or in the one that is already open
     *
     * @param \Closure $callback
     * @return mixed
     */
    protected function atomically(\Closure $callback): mixed
    {
        if ($this->pdo->inTransaction()) {
            return $callback();
        }

        $this->pdo->beginTransaction();

        try {
            $result = $callback();
            $this->pdo->commit();

            return $result;
        } catch (\Throwable $e) {
            try {
                $this->pdo->rollBack();
            } catch (PDOException) {
                throw $e;
            }

            throw $e;
        }
    }

    /**
=======
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
     * Bind values for INSERT or UPDATE operations.
     *
     * @param PDOStatement $stmt
     * @param array $attributes
     * @return void
     */
    protected function bindValuesForInsertOrUpdate(PDOStatement $stmt, array $attributes): void
    {
        $index = 1;
        foreach ($attributes as $value) {
<<<<<<< HEAD
            $this->bindValueAt($stmt, $index++, $value);
=======
            $stmt->bindValue($index++, $value, $this->getPdoParamType($value));
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
        }
    }

    /**
     * Retrieve distinct values for a column
     *
     * @param string $column
     * @return Collection
     */
    public function distinct(string $column): Collection
    {
<<<<<<< HEAD
        $prefix = $this->tableReference() . '.';

        if (str_starts_with($column, $prefix)) {
            $column = substr($column, strlen($prefix));
        }

=======
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
        if (!in_array($column, $this->getTableColumns())) {
            throw new \InvalidArgumentException("Column {$column} does not exist in table {$this->table}");
        }

        $query = clone $this;
        $query->fields = ["DISTINCT {$this->wrapColumn("{$this->tableReference()}.{$column}")}"];
<<<<<<< HEAD
        $query->withoutGrouping();
        $query->lockBeforeAggregate();
=======
        $query->groupBy = [];
        $query->conditions = array_values(array_filter(
            $query->conditions,
            fn($condition) => ($condition['type'] ?? null) !== 'RAW_GROUP_BY'
        ));
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289

        try {
            $stmt = $this->pdo->prepare($query->toSql());
            $query->bindAllValues($stmt);
            $stmt->execute();

            return new Collection('array', $stmt->fetchAll(PDO::FETCH_COLUMN, 0));
        } catch (PDOException $e) {
            throw new PDOException("Database error: " . $e->getMessage());
        }
    }

    /**
     * Increment a column's value by a given amount
     *
     * @param string $column
     * @param int $amount
     * @param array $extra
     * @return int
     */
    public function increment(string $column, int $amount = 1, array $extra = []): int
    {
        return $this->updateColumn($column, $amount, '+', $extra);
    }

    /**
     * Decrement a column's value by a given amount
     *
     * @param string $column
     * @param int $amount
     * @param array $extra
     * @return int
     */
    public function decrement(string $column, int $amount = 1, array $extra = []): int
    {
        return $this->updateColumn($column, $amount, '-', $extra);
    }

    /**
     * Add a where between clause to the query
     *
     * @param string $column
     * @param array $values [min, max]
     * @param string $boolean (AND/OR)
     * @param bool $not
     * @return static
     */
    public function whereBetween(string $column, array $values, string $boolean = 'AND', bool $not = false): self
    {
        $this->assertValidIdentifier($column);

        if (count($values) !== 2) {
            throw new \InvalidArgumentException('whereBetween requires an array with exactly 2 values');
        }

<<<<<<< HEAD
        [$min, $max] = array_values($values);
=======
        [$min, $max] = $values;
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289

        $this->conditions[] = [
            $boolean,
            $column,
            $not ? 'NOT BETWEEN' : 'BETWEEN',
            $min,
            $max,
            'AND'
        ];

        return $this;
    }

    /**
     * Add a or where between clause to the query
     *
     * @param string $column
     * @param array $values [min, max]
     * @return static
     */
    public function orWhereBetween(string $column, array $values): self
    {
        return $this->whereBetween($column, $values, 'OR');
    }

    /**
     * Add a where not between clause to the query
     *
     * @param string $column
     * @param array $values [min, max]
     * @return static
     */
    public function whereNotBetween(string $column, array $values): self
    {
        return $this->whereBetween($column, $values, 'AND', true);
    }

    /**
     * Add a or where not between clause to the query
     *
     * @param string $column
     * @param array $values [min, max]
     * @return static
     */
    public function orWhereNotBetween(string $column, array $values): self
    {
        return $this->whereBetween($column, $values, 'OR', true);
    }

    /**
     * Add a where null clause to the query
     *
     * @param string $column
     * @param string $boolean (AND/OR)
     * @param bool $not
     * @return static
     */
    public function whereNull(string $column, string $boolean = 'AND', bool $not = false): self
    {
        $this->assertValidIdentifier($column);

        $this->conditions[] = [
            $boolean,
            $column,
            $not ? 'IS NOT NULL' : 'IS NULL'
        ];
        return $this;
    }

    /**
     * Add a where not null clause to the query
     *
     * @param string $column
     * @return static
     */
    public function whereNotNull(string $column): self
    {
        return $this->whereNull($column, 'AND', true);
    }

    /**
     * Add an or where null clause to the query
     *
     * @param string $column
     * @return static
     */
    public function orWhereNull(string $column): self
    {
        return $this->whereNull($column, 'OR');
    }

    /**
     * Add an or where not null clause to the query
     *
     * @param string $column
     * @return static
     */
    public function orWhereNotNull(string $column): self
    {
        return $this->whereNull($column, 'OR', true);
    }

    /**
     * Helper method to handle both increment and decrement operations
     *
     * @param string $column
     * @param int $amount
     * @param string $operator + or -
     * @param array $extra
     * @return int
     */
    protected function updateColumn(string $column, int $amount, string $operator, array $extra = []): int
    {
        $this->assertValidWriteIdentifier($column);

        if ($amount <= 0) {
            throw new \InvalidArgumentException("Amount must be positive");
        }

        $column = $this->wrapColumn($column);
<<<<<<< HEAD
        $set = ["{$column} = {$column} {$operator} ?"];

        foreach (array_keys($extra) as $key) {
            $this->assertValidWriteIdentifier($key);
            $set[] = "{$this->wrapColumn($key)} = ?";
        }

        return $this->runWrite(implode(', ', $set), [$amount, ...array_values($extra)])->rowCount();
=======
        $sql = "UPDATE {$this->wrapTable($this->table)} SET {$column} = {$column} {$operator} ?";
        $bindings = [$amount];

        if (!empty($extra)) {
            $extraUpdates = [];
            foreach ($extra as $key => $value) {
                $this->assertValidWriteIdentifier($key);
                $extraUpdates[] = "{$this->wrapColumn($key)} = ?";
                $bindings[] = $value;
            }
            $sql .= ', ' . implode(', ', $extraUpdates);
        }

        [$whereSql, $whereBindings] = $this->buildWhereClause();
        if ($whereSql) {
            $sql .= ' WHERE ' . $whereSql;
        }

        try {
            $stmt = $this->pdo->prepare($sql);

            $index = 1;
            foreach ($bindings as $value) {
                $stmt->bindValue($index++, $value, $this->getPdoParamType($value));
            }
            foreach ($whereBindings as $value) {
                $stmt->bindValue($index++, $value, $this->getPdoParamType($value));
            }

            $stmt->execute();
            return $stmt->rowCount();
        } catch (PDOException $e) {
            throw new PDOException("Database error: " . $e->getMessage());
        }
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
    }

    /**
     * Get the PDO param type for a value.
     *
     * @param mixed $value
     * @return int
     */
    protected function getPdoParamType($value): int
    {
        if (is_int($value)) {
            return PDO::PARAM_INT;
        }

        if (is_bool($value)) {
            return PDO::PARAM_BOOL;
        }

        if (is_null($value)) {
            return PDO::PARAM_NULL;
        }

        return PDO::PARAM_STR;
    }

    /**
     * Exclude columns from the select query
     *
     * @param string|array ...$columns
     * @return static
     */
    public function omit(string|array ...$columns): self
    {
        $columns = count($columns) === 1 && is_array($columns[0])
            ? $columns[0]
            : $columns;

        if ($this->fields === ['*']) {
            $this->fields = $this->getTableColumns();
        }

        $this->fields = array_diff($this->fields, $columns);

        return $this;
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
        if (str_starts_with($method, 'where')) {
            return $this->resolveDynamicKeyToCondition($method, $parameters);
        }

        throw new \BadMethodCallException(sprintf(
            'Method %s::%s does not exist.',
            static::class,
            $method
        ));
    }

    /**
     * Handle dynamic "where" clause methods.
     *
     * @param string $method
     * @param array $parameters
     * @return static
     */
    protected function resolveDynamicKeyToCondition(string $method, array $parameters): self
    {
        $column = $this->camelToSnake(lcfirst(substr($method, 5)));

        $operator = '=';
        $value = $parameters[0] ?? null;

        if (count($parameters) === 2) {
            $operator = $parameters[0];
            $value = $parameters[1];
        }

<<<<<<< HEAD
=======
        if ($value === null) {
            if ($operator === '=') {
                return $this->whereNull($column);
            } elseif ($operator === '!=') {
                return $this->whereNotNull($column);
            }
        }

>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
        return $this->where($column, $operator, $value);
    }

    /**
     * Add a WHERE LIKE condition with driver-agnostic case handling.
     *
     * @param string $field
     * @param string $value
     * @param bool $caseSensitive
     * @return static
     */
    public function whereLike(string $field, string $value, bool $caseSensitive = false): self
    {
        return $this->addLikeCondition($field, $value, $caseSensitive, 'AND');
    }

    /**
     * Add an OR WHERE LIKE condition with driver-agnostic case handling.
     *
     * @param string $field
     * @param string $value
     * @param bool $caseSensitive
     * @return static
     */
    public function orWhereLike(string $field, string $value, bool $caseSensitive = false): self
    {
        return $this->addLikeCondition($field, $value, $caseSensitive, 'OR');
    }

    /**
     * Convert camelCase to snake_case for column names
     *
     * @param string $input
     * @return string
     */
    protected function camelToSnake(string $input): string
    {
        return strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $input));
    }

    /**
     * Reset the builder state
     *
     * @return static
     */
    public function reset(): self
    {
        $this->fields = ['*'];
        $this->conditions = [];
        $this->orderBy = [];
        $this->groupBy = [];
        $this->limit = null;
        $this->offset = null;
        $this->lock = null;
        $this->joins = [];

        return $this;
    }
}
