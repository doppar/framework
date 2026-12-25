<?php

namespace Phaseolies\Database\Entity\Query;

trait InteractsWithCursorPagination
{
    /**
     * Cursor pagination with forward only support
     *
     * @param int $perPage
     * @param string $cursorColumn
     * @param string $direction asc|desc
     * @param string|null $cursor
     * @return array
     */
    public function cursorPaginate(int $perPage = 15, string $cursorColumn = 'id', string $direction = 'asc', ?string $cursor = null): array
    {
        $perPage     = $perPage > 0 ? $perPage : 15;
        $direction   = strtolower($direction) === 'desc' ? 'desc' : 'asc';
        $cursorValue = $cursor ? $this->decodeCursor($cursor) : null;

        [$query, $key] = $this->newKeysetQuery($cursorColumn, $direction, $cursorValue);

        $items   = $query->limit($perPage + 1)->get()->all();
        $hasMore = count($items) > $perPage;

        if ($hasMore) {
            array_pop($items);
        }

        $nextCursor = $hasMore ? $this->encodeCursor($this->getCursorValue(end($items), $key)) : null;
        $items      = $this->withoutKeysetAlias($items);

        $path    = $this->getCurrentPath();
        $nextUrl = $nextCursor
            ? "{$path}?cursor={$nextCursor}&per_page={$perPage}&direction={$direction}"
            : null;

        return [
            'data'          => $items,
            'per_page'      => $perPage,
            'next_cursor'   => $nextCursor,
            'next_page_url' => $nextUrl,
            'has_more'      => $hasMore,
            'direction'     => $direction,
        ];
    }

    /**
     * Get the query for the rows that come after a key, and the name its rows carry the key by
     *
     * @param string $column
     * @param string $direction
     * @param mixed $after
     * @return array{0: static, 1: string}
     * @throws \LogicException
     */
    protected function newKeysetQuery(string $column, string $direction = 'asc', mixed $after = null): array
    {
        $this->assertValidIdentifier($column);

        $query = (clone $this)->groupConditions();
        $query->orderBy = [];
        $query->offset = null;

        if ($query->having !== [] && !$query->isGroupedBy($column)) {
            throw new \LogicException("Cannot page a having() query by \"{$column}\", because it is not grouped by it.");
        }

        $segments = explode('.', $column);
        $key = end($segments);

        if ($query->joins !== []) {
            $column = count($segments) > 1 ? $column : "{$this->tableReference()}.{$column}";
            $key = 'doppar_cursor';
            $query->fields[] = "{$column} as {$key}";
        } elseif (array_intersect($query->fields, ['*', "{$this->tableReference()}.*", $key, $column, "{$this->tableReference()}.{$key}"]) === []) {
            $query->fields[] = $column;
        }

        if ($after !== null) {
            $query->where($column, $direction === 'desc' ? '<' : '>', $after);
        }

        return [$query->orderBy($column, $direction), $key];
    }

    /**
     * Remove the key that a joined keyset query adds to its rows
     *
     * @param array $items
     * @return array
     */
    protected function withoutKeysetAlias(array $items): array
    {
        foreach ($items as $index => $item) {
            unset($item['doppar_cursor']);
            $items[$index] = $item;
        }

        return $items;
    }

    /**
     * Encode a cursor value to a URL-safe base64 string
     *
     * @param mixed $value
     * @return string
     */
    protected function encodeCursor(mixed $value): string
    {
        return rtrim(strtr(base64_encode(json_encode(['v' => $value], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }

    /**
     * Decode a cursor string back to its original value
     *
     * @param string $cursor
     * @return mixed
     */
    protected function decodeCursor(string $cursor): mixed
    {
        $decoded = json_decode((string) base64_decode(strtr($cursor, '-_ ', '+/+'), true), true);
        $value = is_array($decoded) ? ($decoded['v'] ?? null) : null;

        return is_scalar($value) ? $value : null;
    }

    /**
     * Extract the stored cursor column value from a model or array item
     *
     * @param mixed $item
     * @param string $column
     * @return mixed
     * @throws \LogicException
     */
    protected function getCursorValue(mixed $item, string $column): mixed
    {
        return $item[$column] ?? throw new \LogicException(
            "Cannot page by \"{$column}\": the column holds NULL. Use a column that always has a value."
        );
    }

    /**
     * Get current request path
     *
     * @return string
     */
    protected function getCurrentPath(): string
    {
        return \Phaseolies\Support\Facades\URL::current();
    }

    /**
     * Get the requested page number, or 1 when it is not a positive integer
     *
     * @return int
     */
    protected function resolveCurrentPage(): int
    {
        $page = filter_var(request()->page, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $page === false ? 1 : $page;
    }

    /**
     * Build the paginate() payload for the requested page
     *
     * @param int $perPage
     * @param int $total
     * @param \Closure(int): array $fetchPage
     * @return array
     */
    protected function buildPagination(int $perPage, int $total, \Closure $fetchPage): array
    {
        $page = $this->resolveCurrentPage();
        $lastPage = max((int) ceil($total / $perPage), 1);
        $offset = $page <= $lastPage ? ($page - 1) * $perPage : null;
        $results = $offset === null ? [] : $fetchPage($offset);
        $path = $this->getCurrentPath();

        return [
            'data' => $results,
            'first_page_url' => "{$path}?page=1",
            'last_page_url' => "{$path}?page={$lastPage}",
            'next_page_url' => $page < $lastPage ? "{$path}?page=" . ($page + 1) : null,
            'previous_page_url' => $page > 1 ? "{$path}?page=" . ($page - 1) : null,
            'path' => $path,
            'from' => empty($results) ? 0 : $offset + 1,
            'to' => empty($results) ? 0 : $offset + count($results),
            'total' => $total,
            'per_page' => $perPage,
            'current_page' => $page,
            'last_page' => $lastPage,
        ];
    }

    /**
     * Build the browse() payload, reading one extra row to know whether another page follows
     *
     * @param int $perPage
     * @param \Closure(int, int): array $fetchRows
     * @return array
     */
    protected function buildCountlessPagination(int $perPage, \Closure $fetchRows): array
    {
        $page = $this->resolveCurrentPage();
        $reachable = $page <= intdiv(PHP_INT_MAX - 1, $perPage);
        $offset = $reachable ? ($page - 1) * $perPage : 0;
        $results = $reachable ? $fetchRows($perPage + 1, $offset) : [];
        $hasMore = count($results) > $perPage;
        $results = array_slice($results, 0, $perPage);
        $path = $this->getCurrentPath();

        return [
            'data' => $results,
            'first_page_url' => "{$path}?page=1",
            'next_page_url' => $hasMore ? "{$path}?page=" . ($page + 1) : null,
            'previous_page_url' => $page > 1 ? "{$path}?page=" . ($page - 1) : null,
            'path' => $path,
            'from' => $results === [] ? 0 : $offset + 1,
            'to' => $results === [] ? 0 : $offset + count($results),
            'per_page' => $perPage,
            'current_page' => $page,
            'has_more' => $hasMore,
        ];
    }
}
