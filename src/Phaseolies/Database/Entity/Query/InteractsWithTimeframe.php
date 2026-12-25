<?php

namespace Phaseolies\Database\Entity\Query;

trait InteractsWithTimeframe
{
    /**
     * The format that a date is compared in, per part of the column
     *
     * @var array<string, string>
     */
    protected const TIMEFRAME_FORMATS = [
        'date' => 'Y-m-d',
        'range' => 'Y-m-d',
        'month' => 'n',
        'year' => 'Y',
        'day' => 'j',
        'time' => 'H:i:s',
    ];

    /**
     * Add a where date clause to the query.
     *
     * @param string $column
     * @param mixed $operator
     * @param mixed $value
     * @param string $boolean
     * @return static
     */
    public function whereDate(string $column, $operator, mixed $value = null, string $boolean = 'AND'): self
    {
        $this->assertValidIdentifier($column);

        if (func_num_args() === 2) {
            $value = $operator;
            $operator = '=';
        }

        return $this->addTimeframeCondition($boolean, $column, 'date', $operator, $value);
    }

    /**
     * Compare a part of a date column with a value
     *
     * @param string $boolean
     * @param string $column
     * @param string $part
     * @param mixed $operator
     * @param mixed $value
     * @return static
     */
    private function addTimeframeCondition(string $boolean, string $column, string $part, mixed $operator, mixed $value): self
    {
        if ($value instanceof \DateTimeInterface) {
            $value = $value->format(self::TIMEFRAME_FORMATS[$part]);
        }

        $expression = $this->timeframeExpression($column, $part);
        $not = $value === null ? $this->nullComparison($operator) : null;

        $this->conditions[] = ($not === null
            ? [$boolean, $expression, $operator, $value]
            : [$boolean, $expression, $not ? 'IS NOT NULL' : 'IS NULL'])
            + ['column' => $column, 'part' => $part];

        return $this;
    }

    /**
     * Compile the SQL that takes a part of a date column
     *
     * @param string $column
     * @param string $part
     * @return string
     */
    protected function timeframeExpression(string $column, string $part): string
    {
        return match ($part) {
            'date' => "DATE({$this->wrapColumn($column)})",
            'range' => $this->date($column),
            'month' => $this->month($column),
            'year' => $this->year($column),
            'day' => $this->day($column),
            'time' => $this->time($column),
            default => throw new \InvalidArgumentException("Unknown date part: {$part}"),
        };
    }

    /**
     * Add an OR where date clause to the query.
     *
     * @param string $column
     * @param mixed $operator
<<<<<<< HEAD
     * @param mixed $value
=======
     * @param string|null $value
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
     * @return static
     */
    public function orWhereDate(string $column, $operator, mixed $value = null): self
    {
        if (func_num_args() === 2) {
            $value = $operator;
            $operator = '=';
        }

        return $this->whereDate($column, $operator, $value, 'OR');
    }

    /**
     * Add a where month clause to the query.
     *
     * @param string $column
     * @param mixed $operator
     * @param mixed $value
     * @param string $boolean
     * @return static
     */
    public function whereMonth(string $column, $operator, mixed $value = null, string $boolean = 'AND'): self
    {
        $this->assertValidIdentifier($column);

        if (func_num_args() === 2) {
            $value = $operator;
            $operator = '=';
        }

        return $this->addTimeframeCondition($boolean, $column, 'month', $operator, $value);
    }

    /**
     * Add an OR where month clause to the query.
     *
     * @param string $column
     * @param mixed $operator
<<<<<<< HEAD
     * @param mixed $value
=======
     * @param string|null $value
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
     * @return static
     */
    public function orWhereMonth(string $column, $operator, mixed $value = null): self
    {
        if (func_num_args() === 2) {
            $value = $operator;
            $operator = '=';
        }

        return $this->whereMonth($column, $operator, $value, 'OR');
    }

    /**
     * Add a where year clause to the query.
     *
     * @param string $column
     * @param mixed $operator
     * @param mixed $value
     * @param string $boolean
     * @return static
     */
    public function whereYear(string $column, $operator, mixed $value = null, string $boolean = 'AND'): self
    {
        $this->assertValidIdentifier($column);

        if (func_num_args() === 2) {
            $value = $operator;
            $operator = '=';
        }

        return $this->addTimeframeCondition($boolean, $column, 'year', $operator, $value);
    }

    /**
     * Add an OR where year clause to the query.
     *
     * @param string $column
     * @param mixed $operator
<<<<<<< HEAD
     * @param mixed $value
=======
     * @param string|null $value
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
     * @return static
     */
    public function orWhereYear(string $column, $operator, mixed $value = null): self
    {
        if (func_num_args() === 2) {
            $value = $operator;
            $operator = '=';
        }

        return $this->whereYear($column, $operator, $value, 'OR');
    }

    /**
     * Add a where day clause to the query.
     *
     * @param string $column
     * @param mixed $operator
     * @param mixed $value
     * @param string $boolean
     * @return static
     */
    public function whereDay(string $column, $operator, mixed $value = null, string $boolean = 'AND'): self
    {
        $this->assertValidIdentifier($column);

        if (func_num_args() === 2) {
            $value = $operator;
            $operator = '=';
        }

        return $this->addTimeframeCondition($boolean, $column, 'day', $operator, $value);
    }

    /**
     * Add an OR where day clause to the query.
     *
     * @param string $column
     * @param mixed $operator
<<<<<<< HEAD
     * @param mixed $value
=======
     * @param string|null $value
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
     * @return static
     */
    public function orWhereDay(string $column, $operator, mixed $value = null): self
    {
        if (func_num_args() === 2) {
            $value = $operator;
            $operator = '=';
        }

        return $this->whereDay($column, $operator, $value, 'OR');
    }

    /**
     * Add a where time clause to the query.
     *
     * @param string $column
     * @param mixed $operator
     * @param mixed $value
     * @param string $boolean
     * @return static
     */
    public function whereTime(string $column, $operator, mixed $value = null, string $boolean = 'AND'): self
    {
        $this->assertValidIdentifier($column);

        if (func_num_args() === 2) {
            $value = $operator;
            $operator = '=';
        }

        return $this->addTimeframeCondition($boolean, $column, 'time', $operator, $value);
    }

    /**
     * Add an OR where time clause to the query.
     *
     * @param string $column
     * @param mixed $operator
<<<<<<< HEAD
     * @param mixed $value
=======
     * @param string|null $value
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
     * @return static
     */
    public function orWhereTime(string $column, $operator, mixed $value = null): self
    {
        if (func_num_args() === 2) {
            $value = $operator;
            $operator = '=';
        }

        return $this->whereTime($column, $operator, $value, 'OR');
    }

    /**
     * Filter records for today's date.
     *
     * @param string $column
     * @return static
     */
    public function whereToday(string $column): self
    {
        return $this->whereDate($column, now()->toDateString());
    }

    /**
     * Filter records for yesterday's date.
     *
     * @param string $column
     * @return static
     */
    public function whereYesterday(string $column): self
    {
        return $this->whereDate($column, now()->subDay()->toDateString());
    }

    /**
     * Filter records for yesterday's date with OR condition.
     *
     * @param string $column
     * @return static
     */
    public function orWhereYesterday(string $column): self
    {
        return $this->orWhereDate($column, now()->subDay()->toDateString());
    }

    /**
     * Filter records for this month.
     *
     * @param string $column
     * @return static
     */
    public function whereThisMonth(string $column): self
    {
        return $this->whereMonth($column, now()->month);
    }

    /**
     * Filter records for last month.
     *
     * @param string $column
     * @return static
     */
    public function whereLastMonth(string $column): self
    {
        return $this->whereMonth($column, now()->startOfMonth()->subMonth()->month);
    }

    /**
     * Filter records for this year.
     *
     * @param string $column
     * @return static
     */
    public function whereThisYear(string $column): self
    {
        return $this->whereYear($column, now()->year);
    }

    /**
     * Filter records for last year.
     *
     * @param string $column
     * @return static
     */
    public function whereLastYear(string $column): self
    {
        return $this->whereYear($column, now()->subYear()->year);
    }

    /**
     * Add a where date between condition (date only, excludes time)
     *
     * @param string $column
     * @param mixed $start
     * @param mixed $end
     * @return static
     */
    public function whereDateBetween(string $column, $start, $end): self
    {
        $this->assertValidIdentifier($column);

        $start = $this->formatDate($start);
        $end = $this->formatDate($end);

        $this->conditions[] = [
            'AND',
            $this->timeframeExpression($column, 'range'),
            'BETWEEN',
            $start,
            $end,
            'AND',
            'column' => $column,
            'part' => 'range'
        ];

        return $this;
    }

    /**
     * Add a where datetime between condition (includes time)
     *
     * @param string $column
     * @param mixed $start
     * @param mixed $end
     * @return static
     */
    public function whereDateTimeBetween(string $column, $start, $end): self
    {
        $start = $this->formatDateTime($start, 'start');
        $end = $this->formatDateTime($end, 'end');

        return $this->whereBetween($column, [$start, $end]);
    }

    /**
     * Format date for database comparison
     *
     * @param mixed $date
     * @return string
     */
    public function formatDate($date): string
    {
        if ($date instanceof \DateTimeInterface) {
            return $date->format('Y-m-d');
        }

        if (is_string($date)) {
            return substr($date, 0, 10);
        }

        throw new \InvalidArgumentException('Invalid date provided');
    }

    /**
     * Format datetime for database comparison with proper time handling
     *
     * @param mixed $date
     * @param string $type 'start' or 'end' to indicate how to handle missing time
     * @return string
     */
    public function formatDateTime($date, string $type = 'start'): string
    {
        if ($date instanceof \DateTimeInterface) {
            return $date->format('Y-m-d H:i:s') . ($date->format('u') !== '000000'
                ? '.' . $date->format('u')
                : '');
        }

        if (is_string($date)) {
            // If it's already a full datetime string, return as-is
            if (strlen($date) > 10 && str_contains($date, ' ')) {
                return $date;
            }

            // If it's just a date string, add appropriate time
            if (strlen($date) === 10) {
                return $type === 'start' 
                    ? $date . ' 00:00:00'
                    : $date . ' 23:59:59';
            }

            return $date;
        }

        throw new \InvalidArgumentException('Invalid date provided');
    }
}
