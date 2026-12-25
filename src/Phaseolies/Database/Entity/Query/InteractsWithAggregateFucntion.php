<?php

namespace Phaseolies\Database\Entity\Query;

trait InteractsWithAggregateFucntion
{
    /**
     * Run a SQL aggregate function and return its raw value.
     *
     * @param string $expression
     * @return mixed
     */
    protected function fetchAggregate(string $expression): mixed
    {
        $query = $this->newAggregateQuery();

        if (empty($query->groupBy) && $query->having === []) {
            $query->orderBy = [];
            $query->limit = null;
            $query->offset = null;
        }

        $query->lockBeforeAggregate();

        $filtered = $query->having === [] ? [] : $query->fieldsBehindGroupedAliases();
        $result = $query->select(["{$expression} as aggregate", ...$filtered])->first();

        return $result->aggregate ?? null;
    }

    /**
     * Run a SQL aggregate function that returns a number.
     *
     * @param string $expression
     * @return float
     */
    protected function runAggregate(string $expression): float
    {
        return (float) ($this->fetchAggregate($expression) ?? 0);
    }

    /**
     * Run MIN or MAX, which keep text and date values as they are.
     *
     * @param string $expression
     * @return mixed
     */
    protected function runExtreme(string $expression): mixed
    {
        $value = $this->fetchAggregate($expression) ?? 0;

        return is_string($value) && !is_numeric($value) ? $value : (float) $value;
    }

    /**
     * Retrieve the sum of the values of a given column
     *
     * @param string $column
     * @return float
     */
    public function sum(string $column): float
    {
        $this->assertValidIdentifier($column);

        return $this->runAggregate("SUM({$this->wrapColumn($column)})");
    }

    /**
     * Retrieve the average of the values of a given column
     *
     * @param string $column
     * @return float
     */
    public function avg(string $column): float
    {
        $this->assertValidIdentifier($column);

        return $this->runAggregate("AVG({$this->wrapColumn($column)})");
    }

    /**
     * Retrieve the minimum value of a given column
     *
     * @param string $column
     * @return mixed
     */
    public function min(string $column)
    {
        $this->assertValidIdentifier($column);

        return $this->runExtreme("MIN({$this->wrapColumn($column)})");
    }

    /**
     * Retrieve the maximum value of a given column
     *
     * @param string $column
     * @return mixed
     */
    public function max(string $column)
    {
        $this->assertValidIdentifier($column);

        return $this->runExtreme("MAX({$this->wrapColumn($column)})");
    }

    /**
     * Retrieve the variance of a column
     *
     * @param string $column
     * @return float
     */
    public function variance(string $column): float
    {
        $expression = $this->getVarianceExpression($column);

        return $this->runAggregate($expression);
    }

    /**
     * Retrieve the standard deviation of a column
     *
     * @param string $column
     * @return float
     */
    public function stdDev(string $column): float
    {
        return $this->shouldComputeStdDevInPhp()
            ? $this->stdDevPhp($column)
            : $this->stdDevSql($column);
    }

    /**
     * Compute standard deviation by fetching variance via SQL and taking sqrt() in PHP
     *
     * @param string $column
     * @return float
     */
    protected function stdDevPhp(string $column): float
    {
        $variance = $this->fetchAggregate($this->getVarianceExpression($column));

        if ($variance === null || !is_numeric($variance) || $variance < 0) {
            return 0.0;
        }

        return (float) sqrt((float) $variance);
    }

    /**
     * Compute standard deviation using a SQL expression provided by Grammar
     *
     * @param string $column
     * @return float
     */
    protected function stdDevSql(string $column): float
    {
        $value = $this->fetchAggregate($this->getStandardDeviation($column));

        if ($value === null || !is_numeric($value) || $value < 0) {
            return 0.0;
        }

        return (float) $value;
    }

    /**
     * Retrieve the grouped concatenation of values
     *
     * @param string $column
     * @param string $separator
     * @return string
     */
    public function groupConcat(string $column, string $separator = ','): string
    {
        $expression = $this->getGroupConcatExpression($column, $separator);

        return (string) $this->fetchAggregate($expression);
    }
}
