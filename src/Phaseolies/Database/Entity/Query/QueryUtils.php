<?php

namespace Phaseolies\Database\Entity\Query;

use RuntimeException;
use Phaseolies\Support\Collection;
use Phaseolies\Database\Entity\Builder;

trait QueryUtils
{
    /**
     * Execute a query and get the result as a key-value dictionary
     *
     * @param string $keyColumn
     * @param string $valueColumn
     * @return Collection
     */
    public function toDictionary(string $keyColumn, string $valueColumn): Collection
    {
        $this->assertValidIdentifier($keyColumn);
        $this->assertValidIdentifier($valueColumn);

        $results = (clone $this)->select([$keyColumn, $valueColumn])->get();
        $dictionary = [];

        foreach ($results as $result) {
            $dictionary[$result->$keyColumn] = $result->$valueColumn;
        }

        return new Collection('array', $dictionary);
    }

    /**
     * Execute a query and get the difference between two columns
     *
     * @param string $column1
     * @param string $column2
     * @param string $alias
     * @return Collection
     */
    public function toDiff(string $column1, string $column2, string $alias = 'difference'): Collection
    {
        $this->assertValidIdentifier($column1);
        $this->assertValidIdentifier($column2);
        $this->assertValidAlias($alias);

        return (clone $this)->select("{$this->wrapColumn($column1)} - {$this->wrapColumn($column2)} as {$this->wrapColumn($alias)}")->get();
    }

    /**
     * Execute a query and get the result as a nested tree structure
     *
     * @param string $primaryKey
     * @param string $parentColumn
     * @param string $index
     * @return Collection
     */
    public function toTree(string $primaryKey, string $parentColumn, string $index = 'children'): Collection
    {
        $items = $this->get();
        $grouped = [];
        $visited = [];

        foreach ($items as $item) {
            $parentId = $item->$parentColumn;
            $parentId = $parentId === null ? '' : $parentId;
            if (!isset($grouped[$parentId])) {
                $grouped[$parentId] = [];
            }
            $grouped[$parentId][] = $item;
        }

        $buildTree = function ($parentId = null) use (&$buildTree, &$visited, $grouped, $index, $primaryKey) {
            $branch = [];
            $parentId = $parentId === null ? '' : $parentId;

            if (isset($grouped[$parentId])) {
                foreach ($grouped[$parentId] as $item) {
                    $itemId = $item->$primaryKey;

                    // Check for circular reference
                    if (isset($visited[$itemId])) {
                        throw new \RuntimeException("Circular reference detected in tree structure for item ID: {$itemId}");
                    }

                    $visited[$itemId] = true;
                    $children = $buildTree($itemId);
                    unset($visited[$itemId]); // Backtrack

                    if (!empty($children)) {
                        $item->setRelation($index, new Collection($this->modelClass, $children));
                    }
                    $branch[] = $item;
                }
            }

            return $branch;
        };

        $treeArray = $buildTree();

        return new Collection($this->modelClass, $treeArray);
    }

    /**
     * Execute a query and get the ratio between two columns
     *
     * @param string $numerator
     * @param string $denominator
     * @param string $alias
     * @param int $precision
     * @return Collection
     */
    public function toRatio(string $numerator, string $denominator, string $alias = 'ratio', int $precision = 2): Collection
    {
        $this->assertValidIdentifier($numerator);
        $this->assertValidIdentifier($denominator);
        $this->assertValidAlias($alias);

        $ratio = "{$this->wrapColumn($numerator)} / NULLIF({$this->wrapColumn($denominator)}, 0)";

        $ratio = match ($this->getDriver()) {
            'pgsql' => "CAST(1.0 * {$ratio} AS numeric)",
            'sqlite' => "1.0 * {$ratio}",
            default => $ratio,
        };

        return (clone $this)->selectRaw("ROUND({$ratio}, {$precision}) as {$this->wrapColumn($alias)}")->get();
    }

    /**
     * Execute a query with a random sample
     *
     * @param int $limit
     * @return Builder
     */
    public function random(int $limit): Builder
    {
        return $this->orderByRaw($this->rand())->limit($limit);
    }

    /**
     * Search a JSON column
     *
     * @param string $column
     * @param string $path
     * @param mixed $value
     * @param string $boolean
     * @return self
     */
    public function whereJson(string $column, string $path, $value, string $boolean = 'AND'): self
    {
        if (is_array($value)) {
            array_walk_recursive($value, fn(&$item) => $item = $this->normalizeBinding($item));
        } else {
            $value = $this->normalizeBinding($value);
        }

        [$expression, $bindings] = $this->jsonContains($column, $path, $value);

        return $this->whereRaw($expression, $bindings, $boolean);
    }

    /**
     * Execute a query with a case-insensitive pattern matching filter
     *
     * @param string $column
     * @param string $pattern
     * @return Builder
     */
    public function iLike(string $column, string $pattern): Builder
    {
        $this->assertValidIdentifier($column);

        return $this->whereRaw("LOWER({$this->textColumn($column)}) LIKE LOWER(?)", [$pattern]);
    }

    /**
     * Execute a query with a custom transformation function
     *
     * @param callable $callback
     * @param string $alias
     * @return self
     */
    public function transformBy(callable $callback, string $alias = 'transformed'): self
    {
        $transformationBuilder = new self($this->pdo, $this->table, $this->modelClass, $this->rowPerPage, $this->connectionName);

        $expression = $callback($transformationBuilder);
        $bindings = [];

        // If the function didn't return a string, use the builder's SQL
        if (!is_string($expression)) {
            $transformationBuilder = $expression instanceof self ? $expression : $transformationBuilder;
            $expression = $transformationBuilder->toSql();
            $bindings = array_map($this->normalizeBinding(...), $transformationBuilder->getSelectBindings());
        }

        $this->assertValidAlias($alias);

        if (str_contains($expression, ' ')) {
            $expression = "({$expression})";
        }

        $this->selectRaw("{$expression} as {$this->wrapColumn($alias)}", $bindings);

        return $this;
    }

    /**
     * Execute a query with a pattern matching filter
     *
     * @param string $column
     * @param string $pattern
     * @param string $type
     * @return Builder
     */
    public function wherePattern(string $column, string $pattern, string $type = 'LIKE'): Builder
    {
        $this->assertValidIdentifier($column);
        $type = $this->normalizeOperator($type, self::PATTERN_OPERATORS, 'pattern');

        return $this->whereRaw("{$this->textColumn($column)} {$type} ?", [$pattern]);
    }

    /**
     * Get a column to match a pattern against, as text where the database requires it
     *
     * @param string $column
     * @return string
     */
    private function textColumn(string $column): string
    {
        return $this->wrapColumn($column) . ($this->getDriver() === 'pgsql' ? '::text' : '');
    }

    /**
     * Execute a query with a first/last value in window with partitioning
     *
     * @param string $column
     * @param string $orderColumn
     * @param string $partitionColumn
     * @param bool $first
     * @param string $alias
     * @return Builder
     */
    public function firstLastInWindow(
        string $column,
        string $orderColumn,
        string $partitionColumn,
        bool $first = true,
        string $alias = 'window_value'
    ): Builder {
        $this->assertValidIdentifier($column);
        $this->assertValidIdentifier($orderColumn);
        $this->assertValidIdentifier($partitionColumn);
        $this->assertValidAlias($alias);

        $function = $first ? 'FIRST_VALUE' : 'LAST_VALUE';

        return $this->selectRaw(
            "{$function}({$this->wrapColumn($column)}) OVER (
            PARTITION BY {$this->wrapColumn($partitionColumn)} 
            ORDER BY {$this->wrapColumn($orderColumn)} 
            ROWS BETWEEN UNBOUNDED PRECEDING AND UNBOUNDED FOLLOWING
        ) as {$this->wrapColumn($alias)}"
        );
    }

    /**
     * Execute a query with a running difference calculation
     *
     * @param string $column
     * @param string $orderColumn
     * @param string $alias
     * @return Builder
     */
    public function movingDifference(string $column, string $orderColumn, string $alias = 'running_diff'): Builder
    {
        $this->assertValidIdentifier($column);
        $this->assertValidIdentifier($orderColumn);
        $this->assertValidAlias($alias);

        return $this->selectRaw(
            "{$this->wrapColumn($column)} - LAG({$this->wrapColumn($column)}, 1, 0) OVER (ORDER BY {$this->wrapColumn($orderColumn)}) as {$this->wrapColumn($alias)}"
        );
    }

    /**
     * Execute a query with a moving average calculation
     *
     * @param string $column
     * @param int $windowSize
     * @param string $orderColumn
     * @param string $alias
     * @return Builder
     */
    public function movingAverage(string $column, int $windowSize, string $orderColumn, string $alias = 'moving_avg'): Builder
    {
        $this->assertValidIdentifier($column);
        $this->assertValidIdentifier($orderColumn);
        $this->assertValidAlias($alias);

        return $this->selectRaw(
            "AVG({$this->wrapColumn($column)}) OVER (ORDER BY {$this->wrapColumn($orderColumn)} ROWS BETWEEN ? PRECEDING AND CURRENT ROW) as {$this->wrapColumn($alias)}",
            [$windowSize - 1]
        );
    }
}
