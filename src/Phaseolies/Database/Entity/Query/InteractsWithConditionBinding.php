<?php

namespace Phaseolies\Database\Entity\Query;

use PDOStatement;

trait InteractsWithConditionBinding
{
    /**
     * Get the name the query's FROM clause refers to its table by:
     * the alias for "table as alias" or "table alias", else the table.
     *
     * @return string
     */
    protected function tableReference(): string
    {
        return $this->referenceOf($this->table);
    }

    /**
     * Get the name a table is referred to by: its alias, else the table
     *
     * @param string $table
     * @return string
     */
    protected function referenceOf(string $table): string
    {
        $table = trim($table);

        return preg_match('/^\S+\s+(?:as\s+)?(\S+)$/i', $table, $matches) ? $matches[1] : $table;
    }

    /**
     * Add an IN / NOT IN condition with the given boolean.
     *
     * @param string $boolean
     * @param string $field
     * @param array|BaseBuilder $values
     * @param string $operator
     * @return static
     */
    protected function addInCondition(string $boolean, string $field, array|BaseBuilder $values, string $operator): self
    {
        $this->assertValidIdentifier($field);

        if (strpos($field, '.') === false) {
            $field = "{$this->tableReference()}.{$field}";
        }

        if ($values instanceof BaseBuilder) {
            return $this->addInSubqueryCondition($boolean, $field, $values, $operator);
        }

        $values = array_values($values);
        $placeholders = implode(',', array_fill(0, count($values), '?'));
        $this->conditions[] = [$boolean, $field, $operator, $values, "($placeholders)"];

        return $this;
    }

    /**
     * Build the WHERE clause SQL string for any query type
     *
     * @return array [sql, bindings]
     */
    protected function buildWhereClause(): array
    {
        if (empty($this->conditions)) {
            return ['', []];
        }

        $sqlParts = [];
        $bindings = [];

        foreach ($this->conditions as $condition) {
            if (isset($condition['type'])) {
                // Handle special condition types
                switch ($condition['type']) {
                    case 'RAW_WHERE':
                        $sqlParts[] = $condition['sql'];
                        array_push($bindings, ...array_values($condition['bindings'] ?? []));
                        break;

                    case 'NESTED':
                        [$nestedSql, $nestedBindings] = $condition['query']->buildWhereClause();
                        $sqlParts[] = "({$nestedSql})";
                        $bindings = array_merge($bindings, $nestedBindings);
                        break;

                    case 'EXISTS':
                    case 'NOT EXISTS':
                    case 'IN SUBQUERY':
                        [$subquerySql, $subqueryBindings] = $this->buildSubqueryCondition($condition);
                        $sqlParts[] = $subquerySql;
                        $bindings = array_merge($bindings, $subqueryBindings);
                        break;

                    case 'COLUMN':
                        $sqlParts[] = "{$this->wrapColumn($condition['first'])} {$condition['operator']} {$this->wrapColumn($condition['second'])}";
                        break;

                    case 'RAW_GROUP_BY':
                        break;
                }
            } else {
                // Handle regular conditions
                [$conditionSql, $conditionBindings] = $this->buildCondition($condition);
                $sqlParts[] = $conditionSql;
                $bindings = array_merge($bindings, $conditionBindings);
            }
        }

        $sql = implode(' ', $this->formatConditionStrings($sqlParts));
        return [$sql, $bindings];
    }

    /**
     * Build a single condition into SQL and extract bindings
     *
     * @param array $condition
     * @return array [sql, bindings]
     */
    protected function buildCondition(array $condition): array
    {
        $boolean = $condition[0] ?? 'AND';
        $column = $this->wrapColumn($condition[1] ?? '');
        $operator = $condition[2] ?? '';
        $value = $condition[3] ?? null;
        $extra = $condition[4] ?? null;

        $bindings = [];
        $sql = '';

        // Handle different operator types
        switch ($operator) {
            case 'IS NULL':
            case 'IS NOT NULL':
                $sql = "{$column} {$operator}";
                break;

            case 'BETWEEN':
            case 'NOT BETWEEN':
                $sql = "{$column} {$operator} ? AND ?";
                $bindings = [$value, $extra];
                break;

            case 'IN':
            case 'NOT IN':
                if (empty($value)) {
                    // Empty IN clause is always false, empty NOT IN always true
                    $sql = $operator === 'IN' ? "1=0" : "1=1";
                } else {
                    $placeholders = implode(',', array_fill(0, count($value), '?'));
                    $sql = "{$column} {$operator} ({$placeholders})";
                    $bindings = $value;
                }
                break;

            default:
                // Operators reach here straight from where()/orWhere() and the
                // date helpers, so they must be checked before interpolation.
                $operator = $this->assertValidOperator($operator);

                if (str_contains($operator, 'LIKE') && $this->getDriver() === 'pgsql') {
                    $column .= '::text';
                }

                $sql = "{$column} {$operator} ?";
                $bindings = [$value];
                break;
        }

        return [$sql, $bindings];
    }

    /**
     * Format condition strings with boolean operators
     *
     * @param array $conditionStrings
     * @return array
     */
    protected function formatConditionStrings(array $conditionStrings): array
    {
        $formatted = [];
        $sqlIndex = 0;

        foreach ($this->conditions as $index => $condition) {
            $hasType = isset($condition['type']);

            if ($hasType && $condition['type'] === 'RAW_GROUP_BY') {
                continue;
            }

            if ($hasType) {
                $boolean = $condition['boolean'] ?? ($sqlIndex > 0 ? 'AND' : '');
            } else {
                $boolean = $condition[0] ?? ($sqlIndex > 0 ? 'AND' : '');
            }

            if ($sqlIndex > 0 && $boolean) {
                $formatted[] = $boolean;
            }

            $formatted[] = $conditionStrings[$sqlIndex];
            $sqlIndex++;
        }

        return $formatted;
    }

    /**
     * Get the bindings of a SELECT in the order its placeholders appear
     *
     * @return array
     */
    protected function getSelectBindings(): array
    {
        [, $bindings] = $this->buildWhereClause();

        return [
            ...$this->getUnionBindings(),
            ...$this->getJoinBindings(),
            ...$bindings,
            ...$this->getGroupBindings(),
            ...$this->getHavingBindings(),
            ...$this->getOrderBindings(),
        ];
    }

    /**
     * Get the bindings of the GROUP BY clause
     *
     * @return array
     */
    protected function getGroupBindings(): array
    {
        $bindings = [];

        foreach ($this->conditions as $condition) {
            if (($condition['type'] ?? null) === 'RAW_GROUP_BY') {
                array_push($bindings, ...array_values($condition['bindings'] ?? []));
            }
        }

        return $bindings;
    }

    /**
     * Get the bindings of the ORDER BY clause
     *
     * @return array
     */
    protected function getOrderBindings(): array
    {
        $bindings = [];

        foreach ($this->orderBy as $order) {
            array_push($bindings, ...array_values($order['bindings'] ?? []));
        }

        return $bindings;
    }

    /**
     * Bind the values of a SELECT built by toSql()
     *
     * @param PDOStatement $stmt
     * @return void
     */
    protected function bindAllValues(PDOStatement $stmt): void
    {
        $this->bindValuesInOrder($stmt, $this->getSelectBindings());
    }

    /**
     * Bind values to consecutive positional placeholders
     *
     * @param PDOStatement $stmt
     * @param array $bindings
     * @return void
     */
    protected function bindValuesInOrder(PDOStatement $stmt, array $bindings): void
    {
        $index = 1;

        foreach ($bindings as $value) {
            $this->bindValueAt($stmt, $index++, $value);
        }
    }

    /**
     * Bind one value to a positional placeholder
     *
     * @param PDOStatement $stmt
     * @param int $position
     * @param mixed $value
     * @return void
     */
    protected function bindValueAt(PDOStatement $stmt, int $position, mixed $value): void
    {
        $value = $this->normalizeBinding($value);

        $stmt->bindValue($position, $value, $this->getPdoParamType($value));
    }

    /**
     * Turn a value into one that PDO can bind
     *
     * @param mixed $value
     * @return mixed
     */
    protected function normalizeBinding(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \UnitEnum => $value->name,
            $value instanceof \Stringable => (string) $value,
            $value instanceof \DateTimeInterface => $this->formatDateTime($value),
            is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            default => $value,
        };
    }

    /**
     * Replace the ? placeholders of a raw expression with quoted values
     *
     * @param string $expression
     * @param array $bindings
     * @return string
     * @throws \InvalidArgumentException
     */
    protected function interpolateRawBindings(string $expression, array $bindings): string
    {
        if (empty($bindings)) {
            return $expression;
        }

        $bindings = array_values($bindings);
        $replaced = 0;

        $sql = $this->replacePlaceholders($expression, function (int $position) use ($bindings, &$replaced): string {
            if (!array_key_exists($position, $bindings)) {
                throw new \InvalidArgumentException('The raw expression has more placeholders than bindings.');
            }

            $replaced++;

            return $this->quoteRawValue($bindings[$position]);
        });

        if ($replaced !== count($bindings)) {
            throw new \InvalidArgumentException('The raw expression has fewer placeholders than bindings.');
        }

        return $sql;
    }

    /**
     * Replace each ? placeholder of a raw expression, leaving quoted text alone
     *
     * @param string $expression
     * @param \Closure(int): string $replace
     * @return string
     */
    protected function replacePlaceholders(string $expression, \Closure $replace): string
    {
        $position = 0;

        return preg_replace_callback(
            "/{$this->quotedSqlPattern()}|\?\?|\?/s",
            function (array $match) use ($replace, &$position): string {
                return $match[0] === '?' ? $replace($position++) : $match[0];
            },
            $expression
        );
    }

    /**
     * Get the regular expression that matches quoted text and names in SQL
     *
     * @return string
     */
    protected function quotedSqlPattern(): string
    {
        $escape = $this->getDriver() === 'mysql' ? '\\\\.|' : '';
        $quoted = fn(string $quote) => "{$quote}(?:{$escape}{$quote}{$quote}|[^{$quote}" . ($escape === '' ? '' : '\\\\') . "])*{$quote}";

        return $quoted("'") . '|' . $quoted('"') . '|`(?:``|[^`])*`';
    }

    /**
     * Render a value as an SQL literal
     *
     * @param mixed $value
     * @return string
     * @throws \InvalidArgumentException
     */
    protected function quoteRawValue(mixed $value): string
    {
        if ($value instanceof \UnitEnum) {
            $value = $this->normalizeBinding($value);
        }

        return match (true) {
            $value === null => 'NULL',
            is_bool($value) => $value ? 'TRUE' : 'FALSE',
            is_int($value) => (string) $value,
            is_float($value) && is_finite($value) => (string) $value,
            $value instanceof \DateTimeInterface => $this->pdo->quote($value->format('Y-m-d H:i:s')),
            is_string($value), $value instanceof \Stringable => $this->pdo->quote((string) $value),
            default => throw new \InvalidArgumentException(
                'Cannot bind a value of type ' . get_debug_type($value) . ' into a raw expression.'
            ),
        };
    }
}
