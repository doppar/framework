<?php

namespace Phaseolies\Database\Temporal;

use PDO;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Support\Collection;

class TemporalBuilder extends Builder
{
    /**
     * The target point-in-time for history queries.
     *
     * @var string
     */
    protected string $datetime;

    /**
     * The branch these history queries are scoped to.
     *
     * @var string
     */
    protected string $branch;

    /**
     * @param PDO $pdo
     * @param string $table
     * @param string $modelClass
     * @param int $rowPerPage
     * @param string $datetime
     * @param string $branch
     */
    public function __construct(
        PDO $pdo,
        string $table,
        string $modelClass,
        int $rowPerPage,
        string $datetime,
        string $branch = 'main'
    ) {
        parent::__construct($pdo, $table, $modelClass, $rowPerPage);

        $this->datetime = $this->normalizeDateTime($datetime);
        $this->branch   = $branch;
    }

    /**
     * Return a Collection of model instances as they existed at $this->datetime.
     *
     * Algorithm:
     *   For each distinct record_id in the history table, take the row with the
     *   largest valid_from that is still ≤ $datetime. Exclude records whose last
     *   action was 'deleted'. Hydrate each snapshot into a model instance.
     *   Apply any fluent where / orderBy / limit conditions in PHP.
     *
     * @return Collection
     */
    public function get(): Collection
    {
        $rows   = $this->fetchTemporalRows();
        $models = $this->hydrateSnapshots($rows);
        $models = $this->applyPhpConditions($models);
        $models = $this->applyPhpOrdering($models);
        $models = $this->applyPhpLimit($models);

        return new Collection($this->modelClass, $models);
    }

    /**
     * Return the first model instance as it existed at $this->datetime
     *
     * @return Model|null
     */
    public function first(): ?Model
    {
        $rows = $this->fetchTemporalRows();

        if (empty($rows)) {
            return null;
        }

        $models = $this->hydrateSnapshots($rows);
        $models = $this->applyPhpConditions($models);
        $models = $this->applyPhpOrdering($models);

        return $models[$this->offset ?? 0] ?? null;
    }

    /**
     * Find a specific record by primary key as it existed at $this->datetime.
     *
     * @param int|string $id
     * @return Model|null
     */
    public function find($id): ?Model
    {
        $historyTable = TemporalManager::historyTable($this->table, $this->modelClass);
        $hasBranch    = $this->hasBranchColumn($historyTable);

        $sql = "
            SELECT snapshot, action
            FROM   {$historyTable}
            WHERE  record_id = ?
            AND    valid_from <= ?"
            . ($hasBranch ? ' AND branch = ?' : '') . "
            ORDER  BY valid_from DESC, history_id DESC
            LIMIT  1
        ";

        $params = [$id, $this->datetime];
        if ($hasBranch) {
            $params[] = $this->branch;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        // The latest row decides: if the record was deleted by then, it did not exist.
        if (!$row || $row['action'] === 'deleted') {
            return null;
        }

        return $this->hydrateOne($row['snapshot']);
    }

    /**
     * Count the records that matched at that point in time
     *
     * @param string $column
     * @return int
     */
    public function count(string $column = '*'): int
    {
        return count($this->valuesOf($column));
    }

    /**
     * Whether any record matched at that point in time
     *
     * @return bool
     */
    public function exists(): bool
    {
        return $this->first() !== null;
    }

    /**
     * Get the sum of a column at that point in time
     *
     * @param string $column
     * @return float
     */
    public function sum(string $column): float
    {
        return (float) array_sum($this->valuesOf($column));
    }

    /**
     * Get the average of a column at that point in time
     *
     * @param string $column
     * @return float
     */
    public function avg(string $column): float
    {
        $values = $this->valuesOf($column);

        return $values === [] ? 0.0 : array_sum($values) / count($values);
    }

    /**
     * Get the lowest value of a column at that point in time
     *
     * @param string $column
     * @return mixed
     */
    public function min(string $column)
    {
        $values = $this->valuesOf($column);

        return $values === [] ? null : min($values);
    }

    /**
     * Get the highest value of a column at that point in time
     *
     * @param string $column
     * @return mixed
     */
    public function max(string $column)
    {
        $values = $this->valuesOf($column);

        return $values === [] ? null : max($values);
    }

    /**
     * Get the values a column had on every matching record, leaving out nulls
     *
     * @param string $column
     * @return array
     */
    private function valuesOf(string $column): array
    {
        $query = clone $this;
        $query->limit = null;
        $query->offset = null;

        $rows = iterator_to_array($query->fetchRows(), false);

        return $column === '*'
            ? $rows
            : array_filter(array_column($rows, $column), fn($value) => $value !== null);
    }

    /**
     * Get the matching snapshots as rows
     *
     * @return \Generator
     */
    protected function fetchRows(): \Generator
    {
        foreach ($this->get() as $model) {
            yield $model->getAttributes();
        }
    }

    /**
     * @return static
     * @throws \LogicException
     */
    protected function newAggregateQuery(): static
    {
        throw new \LogicException(
            'Temporal queries support the count(), sum(), avg(), min() and max() aggregates only.'
        );
    }

    /**
     * Refuse to be a subquery, since that would read the live rows
     *
     * @return static
     * @throws \LogicException
     */
    protected function newSubquery(): static
    {
        throw new \LogicException('A temporal query cannot be used as a subquery or in a union. Read its keys first and pass them as an array.');
    }

    /**
     * Refuse to write, since the past cannot be changed and the live rows are not what was queried
     *
     * @param string|null $set
     * @param array $setBindings
     * @return \PDOStatement
     * @throws \LogicException
     */
    protected function runWrite(?string $set = null, array $setBindings = []): \PDOStatement
    {
        throw $this->readOnly();
    }

    /**
     * @param array $attributes
     * @return never
     * @throws \LogicException
     */
    public function insert(array $attributes): never
    {
        throw $this->readOnly();
    }

    /**
     * @param array $rows
     * @param int $chunkSize
     * @return never
     * @throws \LogicException
     */
    public function insertMany(array $rows, int $chunkSize = 100): never
    {
        throw $this->readOnly();
    }

    /**
     * @param array $values
     * @param array|string $uniqueBy
     * @param array|null $updateColumns
     * @param bool $ignoreErrors
     * @return never
     * @throws \LogicException
     */
    public function upsert(array $values, array|string $uniqueBy, ?array $updateColumns = null, bool $ignoreErrors = false): never
    {
        throw $this->readOnly();
    }

    /**
     * Get the error for a write on the past
     *
     * @return \LogicException
     */
    private function readOnly(): \LogicException
    {
        return new \LogicException('Temporal queries are read-only. Query the model itself to change records.');
    }

    /**
     * Refuse the clauses that snapshots cannot answer
     *
     * @return void
     * @throws \LogicException
     */
    private function assertSupportedClauses(): void
    {
        $rawOrders = array_filter($this->orderBy, fn(array $order) => isset($order['type']));

        if ($this->joins !== [] || $this->groupBy !== [] || $this->having !== [] || $rawOrders !== []) {
            throw new \LogicException('Temporal queries do not support joins, groupBy(), having() or orderByRaw().');
        }
    }

    /**
     * Fetch the latest-snapshot-per-record rows from the history table
     *
     * Uses a correlated subquery for broad driver compatibility (MySQL 5.7+,
     * PostgreSQL 9+, SQLite 3.7+).
     *
     * @return array
     */
    private function fetchTemporalRows(): array
    {
        $this->assertSupportedClauses();

        $historyTable = TemporalManager::historyTable($this->table, $this->modelClass);
        $hasBranch    = $this->hasBranchColumn($historyTable);

        $innerBranch = $hasBranch ? ' AND h2.branch = ?' : '';
        $tieBranch   = $hasBranch ? ' AND h3.branch = ?' : '';
        $outerBranch = $hasBranch ? ' AND h1.branch = ?' : '';

        $sql = "
            SELECT h1.snapshot, h1.record_id, h1.action
            FROM   {$historyTable} h1
            WHERE  h1.valid_from = (
                       SELECT MAX(h2.valid_from)
                       FROM   {$historyTable} h2
                       WHERE  h2.record_id  = h1.record_id
                       AND    h2.valid_from <= ?{$innerBranch}
                   )
            AND    h1.history_id = (
                       SELECT MAX(h3.history_id)
                       FROM   {$historyTable} h3
                       WHERE  h3.record_id = h1.record_id
                       AND    h3.valid_from = h1.valid_from{$tieBranch}
                   )
            AND    h1.action != 'deleted'{$outerBranch}
        ";

        $params = [$this->datetime];
        if ($hasBranch) {
            $params[] = $this->branch;
            $params[] = $this->branch;
            $params[] = $this->branch;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Whether the history table has a usable branch column for this model.
     *
     * @param string $historyTable
     * @return bool
     */
    private function hasBranchColumn(string $historyTable): bool
    {
        if (!TemporalManager::isBranchable($this->modelClass)) {
            return false;
        }

        $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        TemporalManager::assertBranchColumn($this->pdo, $historyTable, $driver);
        return true;
    }

    /**
     * Hydrate an array of raw history rows into model instances.
     *
     * @param array $rows
     * @return Model[]
     */
    private function hydrateSnapshots(array $rows): array
    {
        return array_map(
            fn(array $row) => $this->hydrateOne($row['snapshot']),
            $rows
        );
    }

    /**
     * Decode a JSON snapshot string and construct a model instance from it
     *
     * @param string $snapshotJson
     * @return Model
     */
    private function hydrateOne(string $snapshotJson): Model
    {
        $data  = json_decode($snapshotJson, true) ?? [];
        $model = new $this->modelClass($data);
        $this->encryptModelAttributes($model, $this->attributesToEncrypt());
        $model->setOriginalAttributes($model->getAttributes());

        return $model;
    }

    /**
     * Apply the builder's $conditions array as a PHP-level filter on an array
     * of already-hydrated model instances.
     *
     * @param Model[] $models
     * @return Model[]
     */
    private function applyPhpConditions(array $models): array
    {
        if (empty($this->conditions)) {
            return $models;
        }

        return array_values(array_filter(
            $models,
            fn (Model $model) => $this->matchesConditions($model, $this->conditions)
        ));
    }

    /**
     * Check a model against a list of conditions
     *
     * @param Model $model
     * @param array $conditions
     * @return bool
     * @throws \LogicException
     */
    private function matchesConditions(Model $model, array $conditions): bool
    {
        $seen        = false;
        $anyGroup    = false;
        $groupResult = true;

        foreach ($conditions as $condition) {
            if (($condition['type'] ?? null) === 'RAW_GROUP_BY') {
                continue;
            }

            $boolean = strtoupper(isset($condition['type'])
                ? ($condition['boolean'] ?? 'AND')
                : ($condition[0] ?? 'AND'));

            $result = $this->matchesCondition($model, $condition);

            if (!$seen) {
                $groupResult = $result;
                $seen = true;
            } elseif ($boolean === 'OR') {
                $anyGroup    = $anyGroup || $groupResult;
                $groupResult = $result;
            } else {
                $groupResult = $groupResult && $result;
            }
        }

        return !$seen || $anyGroup || $groupResult;
    }

    /**
     * Check a model against a single condition entry.
     *
     * @param Model $model
     * @param array $condition
     * @return bool
     * @throws \LogicException
     */
    private function matchesCondition(Model $model, array $condition): bool
    {
        if (isset($condition['type'])) {
            if ($condition['type'] === 'NESTED') {
                return $this->matchesConditions($model, $condition['query']->conditions);
            }

            throw new \LogicException(
                "Temporal queries filter snapshots in PHP, so {$condition['type']} conditions are not supported. "
                    . 'Use where(), orWhere(), whereIn(), whereNull(), whereBetween() or a nested where() instead.'
            );
        }

        [, $field, $operator, $value] = array_pad($condition, 4, null);
        $extra = $condition[4] ?? null;

        // Strip table prefix if present (e.g. "contracts.status" → "status")
        $column = str_contains($field, '.') ? explode('.', $field, 2)[1] : $field;
        $column = $condition['column'] ?? $column;
        $actual = $this->normalizeBinding($model->getAttributes()[$column] ?? null);

        if (isset($condition['part']) && $actual !== null) {
            $actual = (new \DateTimeImmutable($actual))->format(self::TIMEFRAME_FORMATS[$condition['part']]);
        }

        $value = is_array($value) ? array_map($this->normalizeBinding(...), $value) : $this->normalizeBinding($value);

        return $this->evaluateCondition($actual, $operator, $value, $this->normalizeBinding($extra));
    }

    /**
     * Evaluate a single condition against an actual value.
     *
     * @param mixed $actual
     * @param string $operator
     * @param mixed $value
     * @param mixed $extra
     * @return bool
     */
    private function evaluateCondition(mixed $actual, string $operator, mixed $value, mixed $extra): bool
    {
        $operator = strtoupper($operator);

        if ($actual === null && $operator !== 'IS NULL') {
            return false;
        }

        return match ($operator) {
            '='           => $actual == $value,
            '!='          => $actual != $value,
            '<>'          => $actual != $value,
            '>'           => $actual > $value,
            '>='          => $actual >= $value,
            '<'           => $actual < $value,
            '<='          => $actual <= $value,
            'IS NULL'     => $actual === null,
            'IS NOT NULL' => $actual !== null,
            'IN'          => in_array($actual, (array) $value, strict: false),
            'NOT IN'      => !in_array($actual, (array) $value, strict: false),
            'BETWEEN'     => $actual >= $value && $actual <= $extra,
            'NOT BETWEEN' => $actual < $value  || $actual > $extra,
            'LIKE', 'ILIKE' => $this->phpLike($actual, $value),
            'NOT LIKE'    => !$this->phpLike($actual, $value),
            default       => throw new \LogicException("Temporal queries do not support the {$operator} operator."),
        };
    }

    /**
     * Emulate SQL LIKE pattern matching in PHP.
     * Converts SQL wildcards (% and _) to regex equivalents.
     *
     * @param mixed  $actual
     * @param string $pattern
     * @return bool
     */
    private function phpLike(mixed $actual, string $pattern): bool
    {
        $regex = preg_quote($pattern, '/');
        $regex = str_replace(['%', '_'], ['.*', '.'], $regex);

        return (bool) preg_match('/^' . $regex . '$/isu', (string) $actual);
    }

    /**
     * Apply $this->orderBy clauses to an in-memory model array.
     *
     * @param Model[] $models
     * @return Model[]
     */
    private function applyPhpOrdering(array $models): array
    {
        if (empty($this->orderBy)) {
            return $models;
        }

        usort($models, function (Model $a, Model $b) {
            foreach ($this->orderBy as $order) {
                [$field, $direction] = $order;
                $col = str_contains($field, '.') ? explode('.', $field, 2)[1] : $field;

                $va = $a->{$col} ?? null;
                $vb = $b->{$col} ?? null;

                $cmp = $va <=> $vb;

                if ($cmp !== 0) {
                    return strtoupper($direction) === 'DESC' ? -$cmp : $cmp;
                }
            }

            return 0;
        });

        return $models;
    }

    /**
     * Apply $this->limit and $this->offset to an in-memory model array.
     *
     * @param Model[] $models
     * @return Model[]
     */
    private function applyPhpLimit(array $models): array
    {
        $offset = $this->offset ?? 0;
        $limit  = $this->limit;

        if ($offset > 0) {
            $models = array_slice($models, $offset);
        }

        if ($limit !== null) {
            $models = array_slice($models, 0, $limit);
        }

        return $models;
    }

    /**
     * Normalize a datetime for comparison with `valid_from`
     *
     * @param string $datetime
     * @return string
     */
    private function normalizeDateTime(string $datetime): string
    {
        return TemporalManager::normalizeDateTime($datetime, $this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME));
    }

    /**
     * Expose the resolved datetime for external use (e.g. in TemporalEntry).
     *
     * @return string
     */
    public function getDatetime(): string
    {
        return $this->datetime;
    }

    /**
     * Expose the resolved branch for external use.
     *
     * @return string
     */
    public function getBranch(): string
    {
        return $this->branch;
    }
}
