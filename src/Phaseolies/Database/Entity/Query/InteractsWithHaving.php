<?php

namespace Phaseolies\Database\Entity\Query;

trait InteractsWithHaving
{
    /**
     * The HAVING conditions that filter the groups of the query
     *
     * @var array
     */
    protected array $having = [];

    /**
     * Add a HAVING condition on a selected alias or a column
     *
     * @param string $column
     * @param mixed $operator
     * @param mixed $value
     * @param string $boolean
     * @return static
     */
    public function having(string $column, $operator, mixed $value = null, string $boolean = 'AND'): self
    {
        $this->assertValidIdentifier($column);

        if (func_num_args() === 2) {
            $value = $operator;
            $operator = '=';
        }

        $boolean = $this->normalizeOperator($boolean, ['AND', 'OR'], 'boolean');

        if ($value === null && ($not = $this->nullComparison($operator)) !== null) {
            $operator = $not ? 'IS NOT NULL' : 'IS NULL';
        } else {
            $operator = $this->assertValidOperator($operator);
        }

        $this->having[] = [
            'column' => $column,
            'operator' => $operator,
            'value' => $value,
            'boolean' => $boolean,
        ];

        return $this;
    }

    /**
     * Add an OR HAVING condition on a selected alias or a column
     *
     * @param string $column
     * @param mixed $operator
     * @param mixed $value
     * @return static
     */
    public function orHaving(string $column, $operator, mixed $value = null): self
    {
        return func_num_args() === 2
            ? $this->having($column, '=', $operator, 'OR')
            : $this->having($column, $operator, $value, 'OR');
    }

    /**
     * Add a raw HAVING clause to the query with optional bindings
     *
     * @param string $sql
     * @param array $bindings
     * @param string $boolean
     * @return static
     */
    public function havingRaw(string $sql, array $bindings = [], string $boolean = 'AND'): self
    {
        $this->having[] = [
            'sql' => $sql,
            'bindings' => array_values($bindings),
            'boolean' => $this->normalizeOperator($boolean, ['AND', 'OR'], 'boolean'),
        ];

        return $this;
    }

    /**
     * Add a raw OR HAVING clause to the query with optional bindings
     *
     * @param string $sql
     * @param array $bindings
     * @return static
     */
    public function orHavingRaw(string $sql, array $bindings = []): self
    {
        return $this->havingRaw($sql, $bindings, 'OR');
    }

    /**
     * Group the HAVING conditions set so far, so that the next one applies to all of them
     *
     * @return static
     */
    protected function groupHaving(): static
    {
        if ($this->having !== []) {
            $this->having = [['group' => $this->having, 'boolean' => 'AND']];
        }

        return $this;
    }

    /**
     * Compile the HAVING clause
     *
     * @return string
     */
    protected function compileHaving(): string
    {
        return $this->having === [] ? '' : ' HAVING ' . $this->buildHaving($this->having)[0];
    }

    /**
     * Get the bindings of the HAVING clause
     *
     * @return array
     */
    protected function getHavingBindings(): array
    {
        return $this->having === [] ? [] : $this->buildHaving($this->having)[1];
    }

    /**
     * Build a list of HAVING conditions into SQL and bindings
     *
     * @param array $conditions
     * @return array{0: string, 1: array}
     */
    private function buildHaving(array $conditions): array
    {
        $sql = '';
        $bindings = [];

        foreach ($conditions as $condition) {
            if (isset($condition['group'])) {
                [$part, $values] = $this->buildHaving($condition['group']);
                $part = "({$part})";
            } elseif (isset($condition['sql'])) {
                $values = $condition['bindings'];
                $part = $this->castRawFloats($condition['sql'], $values);
            } else {
                [$part, $values] = $this->buildHavingCondition($condition);
            }

            $sql .= $sql === '' ? $part : " {$condition['boolean']} {$part}";
            array_push($bindings, ...$values);
        }

        return [$sql, $bindings];
    }

    /**
     * Build a HAVING condition on one column
     *
     * @param array $condition
     * @return array{0: string, 1: array}
     */
    private function buildHavingCondition(array $condition): array
    {
        $column = $this->havingExpression($condition['column']);
        $value = $this->normalizeBinding($condition['value']);

        [$sql, $bindings] = $this->buildCondition([$condition['boolean'], $column, $condition['operator'], $value]);

        $comparesNumbers = is_float($value)
            || (is_string($value) && is_numeric($value) && preg_match('/^\(*(?:COUNT|SUM|AVG|TOTAL)\s*\(/i', $column) === 1);

        if ($comparesNumbers && $this->getDriver() === 'sqlite') {
            $sql = substr($sql, 0, -1) . 'CAST(? AS NUMERIC)';
        }

        return [$sql, $bindings];
    }

    /**
     * Cast the float placeholders of a raw clause, which PDO binds as text and SQLite never equals to a number
     *
     * @param string $sql
     * @param array $bindings
     * @return string
     */
    private function castRawFloats(string $sql, array $bindings): string
    {
        if ($this->getDriver() !== 'sqlite' || array_filter($bindings, is_float(...)) === []) {
            return $sql;
        }

        return $this->replacePlaceholders(
            $sql,
            fn(int $position) => is_float($bindings[$position] ?? null) ? 'CAST(? AS NUMERIC)' : '?'
        );
    }

    /**
     * Get the SQL that a HAVING column stands for on the current driver
     *
     * MySQL reads the alias itself, while PostgreSQL only accepts its expression.
     *
     * @param string $column
     * @return string
     */
    private function havingExpression(string $column): string
    {
        $expression = $this->selectedAliases()[$column] ?? null;

        if ($expression !== null && $this->getDriver() === 'mysql') {
            return $this->quoteIdentifier($column);
        }

        if ($expression === null) {
            return $this->groupBy === [] || $this->isGroupedBy($column)
                ? $this->wrapColumn($column)
                : $this->valueOfGroup($column);
        }

        $isGroupValue = $this->groupBy === []
            || str_contains($expression, '(')
            || $this->isGroupedBy($expression)
            || in_array($column, $this->groupBy, true);

        return '(' . ($isGroupValue ? $this->wrapColumn($expression) : $this->valueOfGroup($expression)) . ')';
    }

    /**
     * Get the expression behind every alias the query selects
     *
     * @return array<string, string>
     */
    protected function selectedAliases(): array
    {
        $quoted = $this->quotedSqlPattern();
        $aliases = [];

        foreach ($this->fields as $field) {
            if (preg_match('/\sas\s/i', (string) $field) !== 1) {
                continue;
            }

            preg_match_all("/(?:{$quoted}|(\((?:{$quoted}|[^()'\"`]|(?1))*\))|[^,()'\"`])+/s", (string) $field, $selections);

            foreach ($selections[0] as $selection) {
                [$expression, $alias] = $this->splitAlias($selection);

                if ($alias !== null) {
                    $aliases[$alias] = preg_replace('/^distinct\s+/i', '', $expression);
                }
            }
        }

        return $aliases;
    }

    /**
     * Get the names that the HAVING conditions mention
     *
     * @param array $conditions
     * @return array<int, string>
     */
    private function namesInHaving(array $conditions): array
    {
        $names = [];

        foreach ($conditions as $condition) {
            if (isset($condition['group'])) {
                array_push($names, ...$this->namesInHaving($condition['group']));
                continue;
            }

            preg_match_all('/\w+/', $condition['sql'] ?? $condition['column'], $words);
            array_push($names, ...$words[0]);
        }

        return $names;
    }

    /**
     * Rename the columns of the HAVING conditions
     *
     * @param array $conditions
     * @param \Closure $rename
     * @return array
     */
    protected function renameHavingColumns(array $conditions, \Closure $rename): array
    {
        return array_map(function (array $condition) use ($rename) {
            if (isset($condition['group'])) {
                $condition['group'] = $this->renameHavingColumns($condition['group'], $rename);
            } elseif (isset($condition['column'])) {
                $condition['column'] = $rename($condition['column']);
            }

            return $condition;
        }, $conditions);
    }

    /**
     * Refuse an operation on single rows, which a condition on groups cannot select
     *
     * @param string $operation
     * @return void
     * @throws \LogicException
     */
    protected function assertWithoutHaving(string $operation): void
    {
        if ($this->having !== []) {
            throw new \LogicException("Cannot {$operation} with having(), because it filters groups and not rows.");
        }
    }
}
