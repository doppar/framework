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
        $operator    = $direction === 'asc' ? '>' : '<';
        $cursorValue = $cursor ? $this->decodeCursor($cursor) : null;

        $query = clone $this;

        if ($cursorValue !== null) {
            $query->where($cursorColumn, $operator, $cursorValue);
        }

        $query->orderBy($cursorColumn, strtoupper($direction));
        $query->limit($perPage + 1);

        $results = $query->get();
        $items   = $results->all();

        $hasMore = count($items) > $perPage;

        if ($hasMore) {
            array_pop($items);
        }

        $nextCursor = null;
        if ($hasMore && !empty($items)) {
            $last       = end($items);
            $nextCursor = $this->encodeCursor($this->getCursorValue($last, $cursorColumn));
        }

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
     * Encode a cursor value to a URL-safe base64 string
     *
     * @param mixed $value
     * @return string
     */
    protected function encodeCursor(mixed $value): string
    {
        return base64_encode(json_encode(['v' => $value]));
    }

    /**
     * Decode a cursor string back to its original value
     *
     * @param string $cursor
     * @return mixed
     */
    protected function decodeCursor(string $cursor): mixed
    {
        $decoded = json_decode((string) base64_decode($cursor, true), true);
        $value = is_array($decoded) ? ($decoded['v'] ?? null) : null;

        return is_scalar($value) ? $value : null;
    }

    /**
     * Extract the cursor column value from a model or array item
     *
     * @param mixed $item
     * @param string $column
     * @return mixed
     */
    protected function getCursorValue(mixed $item, string $column): mixed
    {
        if (is_array($item)) {
            return $item[$column] ?? null;
        }

        return $item->{$column} ?? null;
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
}
