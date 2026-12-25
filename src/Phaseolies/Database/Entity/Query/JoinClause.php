<?php

namespace Phaseolies\Database\Entity\Query;

class JoinClause
{
    /**
     * The conditions of the join, in the order they were added
     *
     * @var array
     */
    private array $conditions = [];

    /**
     * Require two columns to compare, or a group of conditions to match
     *
     * @param string|callable $first
     * @param string|null $operator
     * @param string|null $second
     * @return self
     */
    public function on(string|callable $first, ?string $operator = null, ?string $second = null): self
    {
        return $this->addOn('AND', $first, $operator, $second);
    }

    /**
     * Accept two columns that compare, or a group of conditions that matches, as an alternative
     *
     * @param string|callable $first
     * @param string|null $operator
     * @param string|null $second
     * @return self
     */
    public function orOn(string|callable $first, ?string $operator = null, ?string $second = null): self
    {
        return $this->addOn('OR', $first, $operator, $second);
    }

    /**
     * Require a column to compare with a value
     *
     * @param string $column
     * @param mixed $operator
     * @param mixed $value
     * @return self
     */
    public function where(string $column, mixed $operator = null, mixed $value = null): self
    {
        return func_num_args() === 2
            ? $this->addValue('AND', $column, '=', $operator)
            : $this->addValue('AND', $column, $operator, $value);
    }

    /**
     * Accept a column that compares with a value as an alternative
     *
     * @param string $column
     * @param mixed $operator
     * @param mixed $value
     * @return self
     */
    public function orWhere(string $column, mixed $operator = null, mixed $value = null): self
    {
        return func_num_args() === 2
            ? $this->addValue('OR', $column, '=', $operator)
            : $this->addValue('OR', $column, $operator, $value);
    }

    /**
     * Require a column to hold one of the values
     *
     * @param string $column
     * @param array $values
     * @return self
     */
    public function whereIn(string $column, array $values): self
    {
        return $this->addValue('AND', $column, 'IN', array_values($values));
    }

    /**
     * Require a column to hold none of the values
     *
     * @param string $column
     * @param array $values
     * @return self
     */
    public function whereNotIn(string $column, array $values): self
    {
        return $this->addValue('AND', $column, 'NOT IN', array_values($values));
    }

    /**
     * Require a column to be null
     *
     * @param string $column
     * @return self
     */
    public function whereNull(string $column): self
    {
        return $this->addValue('AND', $column, 'IS NULL', null);
    }

    /**
     * Require a column to hold a value
     *
     * @param string $column
     * @return self
     */
    public function whereNotNull(string $column): self
    {
        return $this->addValue('AND', $column, 'IS NOT NULL', null);
    }

    /**
     * Get the conditions of the join
     *
     * @return array
     */
    public function getConditions(): array
    {
        return $this->conditions;
    }

    /**
     * Add a condition on two columns, or a group of conditions
     *
     * @param string $boolean
     * @param string|callable $first
     * @param string|null $operator
     * @param string|null $second
     * @return self
     */
    private function addOn(string $boolean, string|callable $first, ?string $operator, ?string $second): self
    {
        if (!is_string($first)) {
            $group = new self();
            $first($group);

            $this->conditions[] = ['boolean' => $boolean, 'group' => $group->getConditions()];

            return $this;
        }

        if ($second === null) {
            [$operator, $second] = ['=', $operator];
        }

        $this->conditions[] = [
            'boolean' => $boolean,
            'first' => $first,
            'operator' => $operator,
            'second' => $second,
        ];

        return $this;
    }

    /**
     * Add a condition on a column and a value
     *
     * @param string $boolean
     * @param string $column
     * @param mixed $operator
     * @param mixed $value
     * @return self
     */
    private function addValue(string $boolean, string $column, mixed $operator, mixed $value): self
    {
        $this->conditions[] = [
            'boolean' => $boolean,
            'column' => $column,
            'operator' => $operator,
            'value' => $value,
        ];

        return $this;
    }
}
