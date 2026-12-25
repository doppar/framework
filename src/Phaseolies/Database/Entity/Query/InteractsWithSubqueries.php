<?php

namespace Phaseolies\Database\Entity\Query;

trait InteractsWithSubqueries
{
    /**
     * Add a WHERE condition that compares two columns
     *
     * @param string $first
     * @param string|null $operator
     * @param string|null $second
     * @return static
     */
    public function whereColumn(string $first, ?string $operator = null, ?string $second = null): self
    {
        return $this->addColumnCondition('AND', $first, $operator, $second);
    }

    /**
     * Add an OR WHERE condition that compares two columns
     *
     * @param string $first
     * @param string|null $operator
     * @param string|null $second
     * @return static
     */
    public function orWhereColumn(string $first, ?string $operator = null, ?string $second = null): self
    {
        return $this->addColumnCondition('OR', $first, $operator, $second);
    }

    /**
     * Add a WHERE condition that the subquery returns a row
     *
     * @param BaseBuilder $query
     * @return static
     */
    public function whereExists(BaseBuilder $query): self
    {
        return $this->addExistsCondition('AND', 'EXISTS', $query);
    }

    /**
     * Add an OR WHERE condition that the subquery returns a row
     *
     * @param BaseBuilder $query
     * @return static
     */
    public function orWhereExists(BaseBuilder $query): self
    {
        return $this->addExistsCondition('OR', 'EXISTS', $query);
    }

    /**
     * Add a WHERE condition that the subquery returns no row
     *
     * @param BaseBuilder $query
     * @return static
     */
    public function whereNotExists(BaseBuilder $query): self
    {
        return $this->addExistsCondition('AND', 'NOT EXISTS', $query);
    }

    /**
     * Add an OR WHERE condition that the subquery returns no row
     *
     * @param BaseBuilder $query
     * @return static
     */
    public function orWhereNotExists(BaseBuilder $query): self
    {
        return $this->addExistsCondition('OR', 'NOT EXISTS', $query);
    }

    /**
     * Get a copy of the query to use inside another one
     *
     * @return static
     */
    protected function newSubquery(): static
    {
        return clone $this;
    }

    /**
     * Add a condition that compares two columns
     *
     * @param string $boolean
     * @param string $first
     * @param string|null $operator
     * @param string|null $second
     * @return static
     */
    private function addColumnCondition(string $boolean, string $first, ?string $operator, ?string $second): self
    {
        if ($second === null) {
            [$operator, $second] = ['=', $operator];
        }

        $this->assertValidIdentifier($first);
        $this->assertValidIdentifier((string) $second);

        $this->conditions[] = [
            'type' => 'COLUMN',
            'first' => $first,
            'operator' => $this->normalizeOperator($operator, self::JOIN_OPERATORS),
            'second' => $second,
            'boolean' => $boolean,
        ];

        return $this;
    }

    /**
     * Add a condition on whether a subquery returns a row
     *
     * @param string $boolean
     * @param string $type
     * @param BaseBuilder $query
     * @return static
     */
    private function addExistsCondition(string $boolean, string $type, BaseBuilder $query): self
    {
        $this->conditions[] = [
            'type' => $type,
            'query' => $this->adoptSubquery($query),
            'boolean' => $boolean,
        ];

        return $this;
    }

    /**
     * Add a condition on whether a column holds one of the values a subquery returns
     *
     * @param string $boolean
     * @param string $column
     * @param BaseBuilder $query
     * @param string $operator
     * @return static
     * @throws \InvalidArgumentException
     */
    private function addInSubqueryCondition(string $boolean, string $column, BaseBuilder $query, string $operator): self
    {
        $fields = $query->fields;

        for ($source = $query; $fields === ['*'] && $source->unions !== [];) {
            $source = $source->unions[0]['query'];
            $fields = $source->fields;
        }

        if (count($fields) !== 1 || str_ends_with(trim((string) reset($fields)), '*')) {
            throw new \InvalidArgumentException(
                "The subquery compared with \"{$column}\" must select exactly one column. Use select() to choose it."
            );
        }

        $this->conditions[] = [
            'type' => 'IN SUBQUERY',
            'column' => $column,
            'operator' => $operator,
            'query' => $this->adoptSubquery($query),
            'boolean' => $boolean,
        ];

        return $this;
    }

    /**
     * Copy a subquery, so that later changes to it do not matter, and run it on this connection
     *
     * @param BaseBuilder $query
     * @return BaseBuilder
     */
    private function adoptSubquery(BaseBuilder $query): BaseBuilder
    {
        $query = $query->newSubquery();
        $query->pdo = $this->pdo;

        return $query;
    }

    /**
     * Build a condition that holds a subquery into SQL and bindings
     *
     * @param array $condition
     * @return array{0: string, 1: array}
     */
    private function buildSubqueryCondition(array $condition): array
    {
        if (isset($condition['subquery'])) {
            return ["{$condition['type']} ({$condition['subquery']})", $condition['bindings'] ?? []];
        }

        $query = $condition['query'];
        $sql = $query->toSql();

        if ($condition['type'] !== 'IN SUBQUERY') {
            return ["{$condition['type']} ({$sql})", $query->getSelectBindings()];
        }

        if ($this->getDriver() === 'mysql' && ($query->limit !== null || $query->offset !== null)) {
            $sql = "SELECT * FROM ({$sql}) AS doppar_values";
        }

        return ["{$this->wrapColumn($condition['column'])} {$condition['operator']} ({$sql})", $query->getSelectBindings()];
    }

    /**
     * Check if the conditions read the table of the query itself in a subquery
     *
     * @param string $where
     * @return bool
     */
    private function readsItsOwnTable(string $where): bool
    {
        $table = preg_quote($this->baseTable($this->table), '/');

        return preg_match("/\b(?:FROM|JOIN)\s+`?(?:\w+`?\.`?)?{$table}\b/i", $where) === 1;
    }
}
