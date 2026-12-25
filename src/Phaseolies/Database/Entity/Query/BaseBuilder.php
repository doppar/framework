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

        $this->fields = array_map(function ($field) {
            if (is_string($field) && strpos($field, '(') !== false) {
                return $field;
            }
            return $field;
        }, $fields);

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

        if ($value === null) {
            if ($operator === '=') {
                return $this->whereNull($field);
            } elseif ($operator === '!=') {
                return $this->whereNotNull($field);
            }
        }

        $this->conditions[] = ['AND', $field, $operator, $value];

        return $this;
    }

    /**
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

        if ($value === null) {
            if ($operator === '=') {
                return $this->whereNull($field, 'OR');
            } elseif ($operator === '!=') {
                return $this->whereNull($field, 'OR', true);
            }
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
        } else {
            $sql .= implode(', ', $this->wrapColumns($this->fields));
        }

        $sql .= ' FROM ' . $this->wrapTable($this->table);

        foreach ($this->joins as $join) {
            $sql .= ' ' . strtoupper($join['type']) . ' JOIN ' . $this->wrapTable($join['table']) .
                ' ON ' . $this->wrapColumn($join['first']) . ' ' . $join['operator'] . ' ' . $this->wrapColumn($join['second']);
        }

        [$whereSql, $bindings] = $this->buildWhereClause();
        if ($whereSql) {
            $sql .= ' WHERE ' . $whereSql;
        }

        if (!empty($this->groupBy)) {
            $sql .= ' GROUP BY ' . implode(', ', $this->wrapColumns($this->groupBy));
        }

        if (!empty($this->orderBy)) {
            $orderByStrings = array_map(function ($o) {
                if (isset($o['type']) && $o['type'] === 'RAW_ORDER_BY') {
                    return $o['expression'];
                }
                return $this->wrapColumn($o[0]) . ' ' . $o[1];
            }, $this->orderBy);

            $sql .= ' ORDER BY ' . implode(', ', $orderByStrings);
        }

        if ($this->limit !== null) {
            $sql .= ' LIMIT ' . $this->limit;
        }

        if ($this->offset !== null) {
            $sql .= ' OFFSET ' . $this->offset;
        }

        return $sql . $this->compileLock();
    }

    /**
     * Get the list of columns for the table.
     *
     * @return array
     */
    protected function getTableColumns(?string $table = null): array
    {
        $tableName = $table ?? $this->table;
        $sql = $this->getTableColumnsSql($tableName);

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
                        $stmt->bindValue($index++, $row[$column], $this->getPdoParamType($row[$column]));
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

        if (empty($query->groupBy)) {
            $column = $column === '*' ? '*' : $this->quoteIdentifier($column);
            $result = $query->select(["COUNT($column) as aggregate"])->first();

            return (int) ($result->aggregate ?? 0);
        }

        $query->fields = ['COUNT(*)'];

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

        try {
            $stmt = $this->pdo->prepare($sql);
            $this->bindValuesForInsertOrUpdate($stmt, $attributes);
            $stmt->execute();

            return $this->insertedId($attributes);
        } catch (PDOException $e) {
            throw new PDOException("Database error: " . $e->getMessage());
        }
    }

    /**
     * Get the id that the last insert generated, or false without one.
     *
     * PostgreSQL raises an error when no sequence was used, and an error
     * aborts the open transaction, so the lookup runs behind a savepoint.
     *
     * @param array $attributes
     * @return mixed
     */
    protected function insertedId(array $attributes): mixed
    {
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

        try {
            $stmt = $this->pdo->prepare($sql);

            foreach ($bindings as $index => $value) {
                $stmt->bindValue($index + 1, $value, $this->getPdoParamType($value));
            }

            $stmt->execute();

            $rowCount = $stmt->rowCount();

            if ($this->getDriver() === 'mysql' && $rowCount > count($values)) {
                return count($values);
            }

            return $rowCount;
        } catch (PDOException $e) {
            if ($ignoreErrors) {
                return 0;
            }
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
        $setClause = implode(', ', array_map(fn($key) => "$key = ?", $this->wrapColumns(array_keys($attributes))));

        return $this->executeWrite("UPDATE {$this->wrapTable($this->table)} SET $setClause", $attributes);
    }

    /**
     * Delete records from the database.
     *
     * @return bool
     * @throws PDOException
     */
    public function delete(): bool
    {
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
        } catch (PDOException $e) {
            throw new PDOException("Database error: " . $e->getMessage());
        }
    }

    /**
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
            $stmt->bindValue($index++, $value, $this->getPdoParamType($value));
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
        if (!in_array($column, $this->getTableColumns())) {
            throw new \InvalidArgumentException("Column {$column} does not exist in table {$this->table}");
        }

        $query = clone $this;
        $query->fields = ["DISTINCT {$this->wrapColumn("{$this->tableReference()}.{$column}")}"];
        $query->groupBy = [];
        $query->conditions = array_values(array_filter(
            $query->conditions,
            fn($condition) => ($condition['type'] ?? null) !== 'RAW_GROUP_BY'
        ));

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

        [$min, $max] = $values;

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

        if ($value === null) {
            if ($operator === '=') {
                return $this->whereNull($column);
            } elseif ($operator === '!=') {
                return $this->whereNotNull($column);
            }
        }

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
