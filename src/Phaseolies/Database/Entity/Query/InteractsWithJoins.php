<?php

namespace Phaseolies\Database\Entity\Query;

trait InteractsWithJoins
{
    /**
     * The join clauses for the query.
     *
     * @var array
     */
    protected array $joins = [];

    /**
     * Add a join clause to the query, on two columns or on the conditions a callback adds
     *
     * @param string $table
     * @param string|callable $first
     * @param string|null $operator
     * @param string|null $second
     * @param string $type
     * @return static
     * @throws \InvalidArgumentException
     */
    public function join(
        string $table,
        string|callable $first,
        ?string $operator = null,
        ?string $second = null,
        string $type = 'inner'
    ): self {
        $this->assertValidTable($table);

        $clause = new JoinClause();

        if (is_string($first)) {
            $clause->on($first, $operator, $second);
        } else {
            $first($clause);
        }

        $this->joins[] = [
            'table' => $table,
            'type' => $this->normalizeOperator($type, self::JOIN_TYPES, 'join type'),
            'conditions' => $this->validateJoinConditions($clause->getConditions()),
        ];

        return $this;
    }

    /**
     * Join a table, keeping the rows of this query that have no match in it
     *
     * @param string $table
     * @param string|callable $first
     * @param string|null $operator
     * @param string|null $second
     * @return static
     */
    public function leftJoin(string $table, string|callable $first, ?string $operator = null, ?string $second = null): self
    {
        return $this->join($table, $first, $operator, $second, 'left');
    }

    /**
     * Join a table, keeping its rows that have no match in this query
     *
     * @param string $table
     * @param string|callable $first
     * @param string|null $operator
     * @param string|null $second
     * @return static
     */
    public function rightJoin(string $table, string|callable $first, ?string $operator = null, ?string $second = null): self
    {
        return $this->join($table, $first, $operator, $second, 'right');
    }

    /**
     * Combine every row of this query with every row of a table
     *
     * @param string $table
     * @return static
     */
    public function crossJoin(string $table): self
    {
        $this->assertValidTable($table);

        $this->joins[] = ['table' => $table, 'type' => 'CROSS', 'conditions' => []];

        return $this;
    }

    /**
     * Compile the JOIN clauses
     *
     * @return string
     */
    protected function compileJoins(): string
    {
        $sql = '';

        foreach ($this->joins as $join) {
            $type = $join['type'];

            if ($type === 'CROSS' && $join['conditions'] !== [] && $this->getDriver() === 'pgsql') {
                $type = 'INNER';
            }

            $sql .= " {$type} JOIN {$this->wrapTable($join['table'])}";

            if ($join['conditions'] !== []) {
                $sql .= ' ON ' . $this->buildJoinConditions($join['conditions'])[0];
            }
        }

        return $sql;
    }

    /**
     * Get the bindings of the JOIN clauses
     *
     * @return array
     */
    protected function getJoinBindings(): array
    {
        $bindings = [];

        foreach ($this->joins as $join) {
            array_push($bindings, ...$this->buildJoinConditions($join['conditions'])[1]);
        }

        return $bindings;
    }

    /**
     * Build the conditions of a join into SQL and bindings
     *
     * @param array $conditions
     * @return array{0: string, 1: array}
     */
    private function buildJoinConditions(array $conditions): array
    {
        $sql = '';
        $bindings = [];

        foreach ($conditions as $condition) {
            $values = [];

            if (isset($condition['group'])) {
                [$part, $values] = $this->buildJoinConditions($condition['group']);
                $part = "({$part})";
            } elseif (isset($condition['first'])) {
                $part = "{$this->wrapColumn($condition['first'])} {$condition['operator']} {$this->wrapColumn($condition['second'])}";
            } else {
                [$part, $values] = $this->buildCondition([
                    $condition['boolean'],
                    $condition['column'],
                    $condition['operator'],
                    $condition['value'],
                ]);
            }

            $sql .= $sql === '' ? $part : " {$condition['boolean']} {$part}";
            array_push($bindings, ...$values);
        }

        return [$sql, $bindings];
    }

    /**
     * Check the columns and operators of a join and return its normalised conditions
     *
     * @param array $conditions
     * @return array
     * @throws \InvalidArgumentException
     */
    private function validateJoinConditions(array $conditions): array
    {
        if ($conditions === []) {
            throw new \InvalidArgumentException('A join needs at least one condition. Use crossJoin() to join without any.');
        }

        foreach ($conditions as &$condition) {
            if (isset($condition['group'])) {
                $condition['group'] = $this->validateJoinConditions($condition['group']);
                continue;
            }

            if (isset($condition['first'])) {
                $this->assertValidIdentifier($condition['first']);
                $this->assertValidIdentifier((string) $condition['second']);
                $condition['operator'] = $this->normalizeOperator($condition['operator'], self::JOIN_OPERATORS, 'join');
                continue;
            }

            $this->assertValidIdentifier($condition['column']);

            if (in_array($condition['operator'], ['IN', 'NOT IN', 'IS NULL', 'IS NOT NULL'], true)) {
                continue;
            }

            $not = $condition['value'] === null ? $this->nullComparison($condition['operator']) : null;

            $condition['operator'] = match ($not) {
                null => $this->assertValidOperator($condition['operator']),
                true => 'IS NOT NULL',
                false => 'IS NULL',
            };
        }

        return $conditions;
    }
}
