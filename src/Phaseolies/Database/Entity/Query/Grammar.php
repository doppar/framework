<?php

namespace Phaseolies\Database\Entity\Query;

use Phaseolies\Database\ReservedWords;

trait Grammar
{
    /**
     * Matches a plain column name or a table-qualified column name
     *
     * @var string
     */
    private const VALID_IDENTIFIER_PATTERN = '/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?\z/';

    /**
     * Matches a plain, unqualified identifier
     *
     * @var string
     */
    private const VALID_SIMPLE_IDENTIFIER_PATTERN = '/^[A-Za-z_][A-Za-z0-9_]*\z/';

    /**
     * Matches a table name, optionally schema-qualified and aliased
     *
     * @var string
     */
    private const VALID_TABLE_PATTERN = '/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?(\s+(as\s+)?[A-Za-z_][A-Za-z0-9_]*)?\z/i';

    /**
     * Matches a JSON path made of dot-separated keys, e.g. "$.profile.status"
     *
     * @var string
     */
    private const VALID_JSON_PATH_PATTERN = '/^(\$\.)?[A-Za-z0-9_-]+(\.[A-Za-z0-9_-]+)*\z/';

    /**
     * Operators accepted in a WHERE comparison
     *
     * @var array<int, string>
     */
    private const COMPARISON_OPERATORS = [
        '=', '<', '>', '<=', '>=', '<>', '!=', '<=>',
        'LIKE', 'NOT LIKE', 'LIKE BINARY', 'ILIKE', 'NOT ILIKE',
        'REGEXP', 'NOT REGEXP', 'RLIKE', 'NOT RLIKE',
        'GLOB', 'NOT GLOB', 'SIMILAR TO', 'NOT SIMILAR TO',
        '~', '~*', '!~', '!~*',
        '&', '|', '^', '<<', '>>', '&~',
        'IS', 'IS NOT', 'IS DISTINCT FROM', 'IS NOT DISTINCT FROM',
        '@>', '<@', '&&',
    ];

    /**
     * Operators accepted by wherePattern()
     *
     * @var array<int, string>
     */
    protected const PATTERN_OPERATORS = [
        'LIKE', 'NOT LIKE', 'ILIKE', 'NOT ILIKE',
        'REGEXP', 'NOT REGEXP', 'RLIKE', 'NOT RLIKE',
        'GLOB', 'NOT GLOB', 'SIMILAR TO', 'NOT SIMILAR TO',
    ];

    /**
     * Operators accepted in a JOIN ... ON clause
     *
     * @var array<int, string>
     */
    protected const JOIN_OPERATORS = ['=', '<', '>', '<=', '>=', '<>', '!='];

    /**
     * Join types accepted by join()
     *
     * @var array<int, string>
     */
    protected const JOIN_TYPES = [
        'INNER', 'LEFT', 'RIGHT', 'CROSS', 'FULL',
        'LEFT OUTER', 'RIGHT OUTER', 'FULL OUTER',
    ];

    /**
     * Determine if a value is a safe identifier.
     *
     * @param string $identifier
     * @param bool $allowQualified
     * @return bool
     */
    protected static function isValidIdentifier(string $identifier, bool $allowQualified = true): bool
    {
        return (bool) preg_match(
            $allowQualified ? self::VALID_IDENTIFIER_PATTERN : self::VALID_SIMPLE_IDENTIFIER_PATTERN,
            $identifier
        );
    }

    /**
     * Ensure a value used as a column identifier is a safe
     *
     * @param string $identifier
     * @return void
     * @throws \InvalidArgumentException
     */
    protected function assertValidIdentifier(string $identifier): void
    {
        if (!static::isValidIdentifier($identifier)) {
            throw new \InvalidArgumentException(
                "Invalid column identifier \"{$identifier}\". " .
                "Use whereRaw()/orderByRaw()/groupByRaw() to build conditions from raw SQL expressions."
            );
        }
    }

    /**
     * Validate a column name interpolated into a write statement.
     *
     * @param string $identifier
     * @return void
     * @throws \InvalidArgumentException
     */
    protected function assertValidWriteIdentifier(string $identifier): void
    {
        if (!static::isValidIdentifier($identifier, false)) {
            throw new \InvalidArgumentException(
                "Invalid write column identifier \"{$identifier}\"."
            );
        }
    }

    /**
     * Validate an alias interpolated into a select expression.
     *
     * @param string $alias
     * @return void
     * @throws \InvalidArgumentException
     */
    protected function assertValidAlias(string $alias): void
    {
        if (!static::isValidIdentifier($alias, false)) {
            throw new \InvalidArgumentException("Invalid alias \"{$alias}\".");
        }
    }

    /**
     * Validate a table name (optionally aliased) interpolated into a query.
     *
     * @param string $table
     * @return void
     * @throws \InvalidArgumentException
     */
    protected function assertValidTable(string $table): void
    {
        if (!preg_match(self::VALID_TABLE_PATTERN, trim($table))) {
            throw new \InvalidArgumentException("Invalid table identifier \"{$table}\".");
        }
    }

    /**
     * Normalise an operator and ensure it is one of the allowed operators.
     *
     * @param mixed $operator
     * @param array<int, string> $allowed
     * @param string $kind
     * @return string
     * @throws \InvalidArgumentException
     */
    protected function normalizeOperator(mixed $operator, array $allowed, string $kind = 'comparison'): string
    {
        if (is_string($operator)) {
            $normalized = strtoupper(preg_replace('/\s+/', ' ', trim($operator)) ?? '');

            if (in_array($normalized, $allowed, true)) {
                return $normalized;
            }
        }

        $shown = is_scalar($operator) ? (string) $operator : get_debug_type($operator);

        throw new \InvalidArgumentException("Invalid {$kind} operator \"{$shown}\".");
    }

    /**
     * Validate a WHERE comparison operator and return it normalised.
     *
     * @param mixed $operator
     * @return string
     * @throws \InvalidArgumentException
     */
    protected function assertValidOperator(mixed $operator): string
    {
        return $this->normalizeOperator($operator, self::COMPARISON_OPERATORS);
    }

    /**
     * Split a JSON path such as "$.profile.status" into its keys.
     *
     * @param string $path
     * @return array<int, string>
     * @throws \InvalidArgumentException
     */
    protected function jsonPathSegments(string $path): array
    {
        if (!preg_match(self::VALID_JSON_PATH_PATTERN, $path)) {
            throw new \InvalidArgumentException(
                "Invalid JSON path \"{$path}\". Use dot-separated keys, e.g. \"\$.profile.status\"."
            );
        }

        return explode('.', str_starts_with($path, '$.') ? substr($path, 2) : $path);
    }

    /**
     * Validate the rows of a bulk insert and return their columns.
     *
     * @param array $rows
     * @param int $chunkSize
     * @return array<int, string>
     * @throws \InvalidArgumentException
     */
    protected function validateInsertManyRows(array $rows, int $chunkSize): array
    {
        if ($chunkSize <= 0) {
            throw new \InvalidArgumentException('Chunk size must be greater than zero.');
        }

        $first = reset($rows);
        if (!is_array($first) || empty($first)) {
            throw new \InvalidArgumentException('Insert rows must contain at least one column.');
        }

        $columns = array_keys($first);
        foreach ($columns as $column) {
            $this->assertValidWriteIdentifier((string) $column);
        }

        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new \InvalidArgumentException('Each insert row must be an array of column values.');
            }

            if ($missing = array_diff($columns, array_keys($row))) {
                throw new \InvalidArgumentException('All rows must have the same columns. Missing column: ' . reset($missing));
            }

            if ($extra = array_diff(array_keys($row), $columns)) {
                throw new \InvalidArgumentException('All rows must have the same columns. Unexpected column: ' . reset($extra));
            }
        }

        return $columns;
    }

    /**
     * Determine if a value is a callback (closure, invokable or array callable).
     *
     * Strings are never treated as callbacks: names like "date" or "time"
     * pass is_callable() but are column names or values here.
     *
     * @param mixed $value
     * @return bool
     */
    protected function isCallback(mixed $value): bool
    {
        return !is_string($value) && is_callable($value);
    }

    /**
     * Get the current driver
     *
     * @return string
     */
    public function getDriver(): string
    {
        return $this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
    }

    /**
     * Get the random function as per driver
     *
     * @return string
     */
    public function rand(): string
    {
        $randomFunction = match ($this->getDriver()) {
            'sqlite', 'pgsql' => 'RANDOM()',
            default           => 'RAND()',
        };

        return $randomFunction;
    }

    /**
     * Get the SQL query to retrieve table column information
     *
     * @param string $tableName
     * @return string
     * @throws \InvalidArgumentException
     */
    public function getTableColumnsSql(string $tableName): string
    {
        $this->assertValidIdentifier($tableName);

        $segments = explode('.', $tableName);
        $name = $this->quoteIdentifier(array_pop($segments));
        $schema = $segments === [] ? '' : $this->quoteIdentifier($segments[0]) . '.';

        return match ($this->getDriver()) {
            'sqlite' => "PRAGMA {$schema}table_info({$name})",
            'pgsql' => "SELECT attname AS column_name FROM pg_attribute WHERE attrelid ="
                . " COALESCE(to_regclass('{$this->wrapTable($tableName)}'), to_regclass('{$this->quoteIdentifier($tableName)}'))"
                . ' AND attnum > 0 AND NOT attisdropped ORDER BY attnum',
            default => "DESCRIBE {$this->quoteIdentifier($tableName)}",
        };
    }

    /**
     * Get a table name without its alias
     *
     * @param string $table
     * @return string
     */
    protected function baseTable(string $table): string
    {
        return preg_replace('/^(\S+)\s+(?:as\s+)?\w+\z/i', '$1', trim($table, ' '));
    }

    /**
     * Process the result to extract column names based on driver
     *
     * @param array $result
     * @return array
     */
    public function processTableColumnsResult(array $result): array
    {
        return match ($this->getDriver()) {
            'sqlite' => array_column($result, 'name'),
            'pgsql' => array_column($result, 'column_name'),
            'mysql' => $this->processMysqlTableColumns($result),
            default => $this->processMysqlTableColumns($result),
        };
    }

    /**
     * Process MySQL DESCRIBE result to extract column names
     *
     * @param array $result
     * @return array
     */
    protected function processMysqlTableColumns(array $result): array
    {
        $columns = [];
        foreach ($result as $row) {
            // MySQL DESCRIBE returns column name in 'Field' key
            if (isset($row['Field'])) {
                $columns[] = $row['Field'];
            }
            // Fallback for different MySQL drivers
            elseif (isset($row['field'])) {
                $columns[] = $row['field'];
            }
            // Ultimate fallback - try to get first element
            elseif (!empty($row) && is_array($row)) {
                $firstValue = reset($row);
                if (is_string($firstValue)) {
                    $columns[] = $firstValue;
                }
            }
        }

        return $columns;
    }

    /**
     * Get the SQL to list tables for the current database driver
     *
     * @return string
     */
    public function getTablesSql(): string
    {
        return match ($this->getDriver()) {
            'mysql' => "SHOW TABLES",
            'pgsql' => "SELECT table_name FROM information_schema.tables WHERE table_schema = 'public'",
            'sqlite' => "SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'",
            default => "SHOW TABLES"
        };
    }

    /**
     * Get JSON contains expression for the current database driver
     *
     * @param string $column
     * @param string $path
     * @return array [sql_expression, bindings]
     */
    public function jsonContains(string $column, string $path, $value): array
    {
        $this->assertValidIdentifier($column);

        return match ($this->getDriver()) {
            'mysql' => $this->mysqlJsonContains($column, $path, $value),
            'pgsql' => $this->pgsqlJsonContains($column, $path, $value),
            'sqlite' => $this->sqliteJsonContains($column, $path, $value),
            default => $this->mysqlJsonContains($column, $path, $value),
        };
    }

    /**
     * MySQL JSON_CONTAINS implementation
     *
     * @param string $column
     * @param string $path
     * @param mixed $value
     * @return array
     */
    protected function mysqlJsonContains(string $column, string $path, $value): array
    {
        $jsonValue = is_bool($value)
            ? ($value ? 'true' : 'false')
            : json_encode($value);

        $path = $this->rootedJsonPath($path);

        // The path is bound, never interpolated: it often comes from input.
        return [
            "JSON_CONTAINS({$this->quoteIdentifier($column)}, CAST(? AS JSON), ?)",
            [$jsonValue, $path]
        ];
    }

    /**
     * PostgreSQL JSON contains implementation
     *
     * @param string $column
     * @param string $path
     * @param mixed $value
     * @return array
     */
    protected function pgsqlJsonContains(string $column, string $path, $value): array
    {
        $keys = $this->jsonPathSegments($path);

        $jsonAccess = $this->wrapColumn($column) . '::jsonb'
            . str_repeat(' -> CAST(? AS text)', count($keys));

        return [
            "({$jsonAccess}) @> CAST(? AS jsonb)",
            [...$keys, json_encode($value, JSON_THROW_ON_ERROR)],
        ];
    }

    /**
     * SQLite JSON contains implementation
     *
     * @param string $column
     * @param string $path
     * @param mixed $value
     * @return array
     */
    protected function sqliteJsonContains(string $column, string $path, $value): array
    {
        $column = $this->wrapColumn($column);
        $path = $this->rootedJsonPath($path);

        if (is_array($value) && !array_is_list($value)) {
            $sql = [];
            $bindings = [];

            foreach ($value as $key => $item) {
                [$sql[], $itemBindings] = $this->sqliteJsonContains($column, $path . '."' . $key . '"', $item);
                array_push($bindings, ...$itemBindings);
            }

            return ['(' . implode(' AND ', $sql) . ')', $bindings];
        }

        $sql = ["json_type({$column}, ?) " . (is_array($value) ? "= 'array'" : "<> 'object'")];
        $bindings = [$path];

        foreach (is_array($value) ? $value : [$value] as $item) {
            [$match, $matchBindings] = match (true) {
                $item === null => ["type = 'null'", []],
                is_bool($item) => ['type = ?', [$item ? 'true' : 'false']],
                is_int($item), is_float($item) => ["type IN ('integer', 'real') AND value = CAST(? AS NUMERIC)", [$item]],
                is_array($item) => ["type IN ('array', 'object') AND value = json(?)", [json_encode($item, JSON_THROW_ON_ERROR)]],
                default => ["type = 'text' AND value = ?", [(string) $item]],
            };

            $sql[] = "EXISTS (SELECT 1 FROM json_each({$column}, ?) WHERE {$match})";
            array_push($bindings, $path, ...$matchBindings);
        }

        return ['(' . implode(' AND ', $sql) . ')', $bindings];
    }

    /**
     * Start a JSON path with "$.", as MySQL and SQLite require
     *
     * @param string $path
     * @return string
     */
    private function rootedJsonPath(string $path): string
    {
        return str_starts_with($path, '$') ? $path : '$.' . $path;
    }

    /**
     * Extract the last segment from JSON path
     *
     * @param string $path
     * @return string
     */
    protected function getLastPathSegment(string $path): string
    {
        $parts = explode('.', $path);

        return end($parts);
    }

    /**
     * Get the month extraction function for the current database driver
     *
     * @param string $column
     * @return string
     */
    public function month(string $column): string
    {
        $column = $this->wrapColumn($column);

        return match ($this->getDriver()) {
            'mysql' => "MONTH({$column})",
            'pgsql' => "EXTRACT(MONTH FROM {$column})",
            'sqlite' => "CAST(strftime('%m', {$column}) AS INTEGER)",
            default => "MONTH({$column})",
        };
    }

    /**
     * Get the year extraction function for the current database driver
     *
     * @param string $column
     * @return string
     */
    public function year(string $column): string
    {
        $column = $this->wrapColumn($column);

        return match ($this->getDriver()) {
            'mysql' => "YEAR({$column})",
            'pgsql' => "EXTRACT(YEAR FROM {$column})",
            'sqlite' => "CAST(strftime('%Y', {$column}) AS INTEGER)",
            default => "YEAR({$column})",
        };
    }

    /**
     * Get the day extraction function for the current database driver
     *
     * @param string $column
     * @return string
     */
    public function day(string $column): string
    {
        $column = $this->wrapColumn($column);

        return match ($this->getDriver()) {
            'mysql' => "DAY({$column})",
            'pgsql' => "EXTRACT(DAY FROM {$column})",
            'sqlite' => "CAST(strftime('%d', {$column}) AS INTEGER)",
            default => "DAY({$column})",
        };
    }

    /**
     * Get the date part extraction function for the current database driver
     *
     * @param string $column
     * @param string $part
     * @return string
     */
    public function datePart(string $column, string $part): string
    {
        $this->assertValidAlias($part);
        $column = $this->wrapColumn($column);

        return match ($this->getDriver()) {
            'mysql' => match ($part) {
                'month' => "MONTH({$column})",
                'year' => "YEAR({$column})",
                'day' => "DAY({$column})",
                'quarter' => "QUARTER({$column})",
                'week' => "WEEK({$column})",
                'dayofweek' => "DAYOFWEEK({$column})",
                default => "{$part}({$column})"
            },
            'pgsql' => match ($part) {
                'month', 'year', 'day', 'quarter', 'week', 'dow' => "EXTRACT({$part} FROM {$column})",
                'dayofweek' => "EXTRACT(DOW FROM {$column})",
                default => "EXTRACT({$part} FROM {$column})"
            },
            'sqlite' => match ($part) {
                'month' => "CAST(strftime('%m', {$column}) AS INTEGER)",
                'year' => "CAST(strftime('%Y', {$column}) AS INTEGER)",
                'day' => "CAST(strftime('%d', {$column}) AS INTEGER)",
                'quarter' => "((CAST(strftime('%m', {$column}) AS INTEGER) - 1) / 3 + 1)",
                'week' => "CAST(strftime('%W', {$column}) AS INTEGER)",
                'dayofweek' => "CAST(strftime('%w', {$column}) AS INTEGER)",
                default => "strftime('%{$part}', {$column})"
            },
            default => "{$part}({$column})"
        };
    }

    /**
     * Get the time extraction function for the current database driver
     *
     * @param string $column
     * @return string
     */
    public function time(string $column): string
    {
        $column = $this->wrapColumn($column);

        return match ($this->getDriver()) {
            'mysql' => "TIME({$column})",
            'pgsql' => "{$column}::time",
            'sqlite' => "time({$column})",
            default => "TIME({$column})",
        };
    }

    /**
     * Get the hour extraction function for the current database driver
     *
     * @param string $column
     * @return string
     */
    public function hour(string $column): string
    {
        $column = $this->wrapColumn($column);

        return match ($this->getDriver()) {
            'mysql' => "HOUR({$column})",
            'pgsql' => "EXTRACT(HOUR FROM {$column})",
            'sqlite' => "CAST(strftime('%H', {$column}) AS INTEGER)",
            default => "HOUR({$column})",
        };
    }

    /**
     * Get the minute extraction function for the current database driver
     *
     * @param string $column
     * @return string
     */
    public function minute(string $column): string
    {
        $column = $this->wrapColumn($column);

        return match ($this->getDriver()) {
            'mysql' => "MINUTE({$column})",
            'pgsql' => "EXTRACT(MINUTE FROM {$column})",
            'sqlite' => "CAST(strftime('%M', {$column}) AS INTEGER)",
            default => "MINUTE({$column})",
        };
    }

    /**
     * Get the second extraction function for the current database driver
     *
     * @param string $column
     * @return string
     */
    public function second(string $column): string
    {
        $column = $this->wrapColumn($column);

        return match ($this->getDriver()) {
            'mysql' => "SECOND({$column})",
            'pgsql' => "EXTRACT(SECOND FROM {$column})",
            'sqlite' => "CAST(strftime('%S', {$column}) AS INTEGER)",
            default => "SECOND({$column})",
        };
    }

    /**
     * Get the time part extraction function for the current database driver
     *
     * @param string $column
     * @param string $part
     * @return string
     */
    public function timePart(string $column, string $part): string
    {
        $this->assertValidAlias($part);
        $column = $this->wrapColumn($column);

        return match ($this->getDriver()) {
            'mysql' => match ($part) {
                'hour' => "HOUR({$column})",
                'minute' => "MINUTE({$column})",
                'second' => "SECOND({$column})",
                'time' => "TIME({$column})",
                default => "{$part}({$column})"
            },
            'pgsql' => match ($part) {
                'hour', 'minute', 'second' => "EXTRACT({$part} FROM {$column})",
                'time' => "{$column}::time",
                default => "EXTRACT({$part} FROM {$column})"
            },
            'sqlite' => match ($part) {
                'hour' => "CAST(strftime('%H', {$column}) AS INTEGER)",
                'minute' => "CAST(strftime('%M', {$column}) AS INTEGER)",
                'second' => "CAST(strftime('%S', {$column}) AS INTEGER)",
                'time' => "time({$column})",
                default => "strftime('%{$part}', {$column})"
            },
            default => "{$part}({$column})"
        };
    }

    /**
     * Get the date extraction function for the current database driver
     *
     * @param string $column
     * @return string
     */
    public function date(string $column): string
    {
        $column = $this->wrapColumn($column);

        return match ($this->getDriver()) {
            'mysql' => "DATE({$column})",
            'pgsql' => "DATE({$column})",
            'sqlite' => "date({$column})",
            default => "DATE({$column})",
        };
    }

    /**
     * Get the standard deviation function for the current database driver
     *
     * @param string $column
     * @return string
     */
    public function getStandardDeviation(string $column): string
    {
        $this->assertValidIdentifier($column);
        $column = $this->wrapColumn($column);

        return match ($this->getDriver()) {
            'mysql', 'pgsql' => "STDDEV_POP({$column})",
            'sqlite' => "SQRT(AVG({$column} * {$column}) - AVG({$column}) * AVG({$column}))",
            default => "SQRT(AVG({$column} * {$column}) - AVG({$column}) * AVG({$column}))",
        };
    }

    /**
     * Should standard deviation be computed in PHP instead of SQL
     * Only SQLite does not support SQRT function ATM
     *
     * @return bool
     */
    public function shouldComputeStdDevInPhp(): bool
    {
        return $this->getDriver() === 'sqlite';
    }

    /**
     * Get the group concatenation expression for the current database driver
     *
     * @param string $column
     * @param string $separator
     * @return string
     */
    protected function getGroupConcatExpression(string $column, string $separator = ','): string
    {
        $this->assertValidIdentifier($column);
        $column = $this->wrapColumn($column);

        // The separator sits inside a string literal. Quotes or backslashes
        // (an escape character on MySQL) would let it break out of it.
        if (strpbrk($separator, "'\\\0") !== false) {
            throw new \InvalidArgumentException(
                'The group concat separator may not contain quotes, backslashes or NUL bytes.'
            );
        }

        return match ($this->getDriver()) {
            'mysql' => "GROUP_CONCAT({$column} SEPARATOR '{$separator}')",
            'pgsql' => "STRING_AGG({$column}::text, '{$separator}')",
            'sqlite' => "GROUP_CONCAT({$column}, '{$separator}')",
            default => "GROUP_CONCAT({$column} SEPARATOR '{$separator}')",
        };
    }

    /**
     * Get the variance function for the current database driver
     *
     * @param string $column
     * @return string
     */
    public function getVarianceExpression(string $column): string
    {
        $this->assertValidIdentifier($column);
        $column = $this->wrapColumn($column);

        return match ($this->getDriver()) {
            'mysql', 'pgsql' => "VAR_POP({$column})",
            'sqlite' => "(AVG({$column} * {$column}) - AVG({$column}) * AVG({$column}))",
            default => "VARIANCE({$column})",
        };
    }

    /**
     * Generate an UPSERT (insert or update) SQL statement based on the current database driver.
     *
     * @param string $columnsStr
     * @param array $placeholders
     * @param array $updateStatements
     * @param array $uniqueBy
     * @param array $updateColumns
     * @param bool $ignoreErrors
     * @return string
     * @throws \RuntimeException
     */
    public function getUpsertSql(string $columnsStr, array $placeholders, array $updateStatements, array $uniqueBy, array $updateColumns, bool $ignoreErrors): string
    {
        return match ($this->getDriver()) {
            'mysql' => "INSERT " . ($ignoreErrors ? "IGNORE " : "") .
                "INTO {$this->quoteIdentifier($this->table)} ({$columnsStr}) VALUES " .
                implode(', ', $placeholders) .
                " ON DUPLICATE KEY UPDATE " .
                implode(', ', $updateStatements ?: array_map(fn($col) => "`{$col}` = `{$col}`", $uniqueBy)),

            'pgsql' => (function () use ($uniqueBy, $columnsStr, $placeholders, $updateColumns, $updateStatements) {
                $uniqueColumns = implode(', ', array_map(fn($col) => "\"{$col}\"", $uniqueBy));

                $updateStatements = $updateStatements ?: array_map(
                    fn($col) => "\"{$col}\" = EXCLUDED.\"{$col}\"",
                    $updateColumns
                );

<<<<<<< HEAD
                if (empty($updateStatements)) {
                    return "INSERT INTO {$this->quoteIdentifier($this->table)} ({$columnsStr}) VALUES " .
=======
                if ($ignoreErrors || empty($updateStatements)) {
                    return "INSERT INTO \"{$this->table}\" ({$columnsStr}) VALUES " .
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
                        implode(', ', $placeholders) .
                        " ON CONFLICT({$uniqueColumns}) DO NOTHING";
                }

<<<<<<< HEAD
                return "INSERT INTO {$this->quoteIdentifier($this->table)} ({$columnsStr}) VALUES " .
=======
                return "INSERT INTO \"{$this->table}\" ({$columnsStr}) VALUES " .
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
                    implode(', ', $placeholders) .
                    " ON CONFLICT({$uniqueColumns}) DO UPDATE SET " .
                    implode(', ', $updateStatements);
            })(),

            'sqlite' => (function () use ($ignoreErrors, $uniqueBy, $columnsStr, $placeholders, $updateColumns) {
                if ($this->sqliteSupportsOnConflict()) {
                    $uniqueColumns = implode(', ', array_map(fn($col) => "`$col`", $uniqueBy));
<<<<<<< HEAD
                    if (empty($updateColumns)) {
                        return "INSERT INTO {$this->quoteIdentifier($this->table)} ({$columnsStr}) VALUES " .
=======
                    if ($ignoreErrors || empty($updateColumns)) {
                        return "INSERT INTO `{$this->table}` ({$columnsStr}) VALUES " .
>>>>>>> 3388d3eedbf88a45a0cd565044ba6190b3c8c289
                            implode(', ', $placeholders) .
                            " ON CONFLICT({$uniqueColumns}) DO NOTHING";
                    }
                    $updateStatements = array_map(
                        fn($col) => "`$col` = EXCLUDED.`$col`",
                        $updateColumns
                    );
                    return "INSERT INTO {$this->quoteIdentifier($this->table)} ({$columnsStr}) VALUES " .
                        implode(', ', $placeholders) .
                        " ON CONFLICT({$uniqueColumns}) DO UPDATE SET " .
                        implode(', ', $updateStatements);
                }
                return "INSERT OR " . ($ignoreErrors ? "IGNORE" : "REPLACE") .
                    " INTO {$this->quoteIdentifier($this->table)} ({$columnsStr}) VALUES " .
                    implode(', ', $placeholders);
            })(),

            default => throw new \RuntimeException("Unsupported database driver: {$this->getDriver()}"),
        };
    }

    /**
     * Check if SQLite version supports ON CONFLICT clause
     *
     * @return bool
     */
    protected function sqliteSupportsOnConflict(): bool
    {
        if ($this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
            return false;
        }

        try {
            $version = $this->pdo->query('SELECT sqlite_version()')->fetchColumn();
            return version_compare($version, '3.24.0', '>=');
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Internal method to handle LIKE conditions with proper case handling for each driver.
     *
     * @param string $field
     * @param string $value
     * @param bool $caseSensitive
     * @param string $boolean
     * @return static
     */
    protected function addLikeCondition(string $field, string $value, bool $caseSensitive, string $boolean): self
    {
        $this->assertValidIdentifier($field);

        // Intentionally avoiding $caseSensitive search
        $driver = $this->getDriver();
        $likeValue = $this->prepareLikeValue($value);

        switch ($driver) {
            case 'pgsql':
                $operator = 'ILIKE';
                break;
            case 'mysql':
                $operator = 'LIKE';
                break;
            case 'sqlite':
            default:
                $operator = 'LIKE';
        }

        $this->conditions[] = [$boolean, $field, $operator, $likeValue];

        return $this;
    }

    /**
     * Prepare LIKE value by adding wildcards if needed
     *
     * @param string $value
     * @return string
     */
    protected function prepareLikeValue(string $value): string
    {
        if (str_contains($value, '%') || str_contains($value, '_')) {
            return $value;
        }

        return "%{$value}%";
    }

    /**
     * Check if a column is case-sensitive (MySQL specific)
     *
     * @param string $field
     * @return bool
     */
    protected function isCaseSensitiveColumn(string $field): bool
    {
        try {
            // Extract table and column names
            if (str_contains($field, '.')) {
                [$table, $column] = explode('.', $field, 2);
                // Remove backticks if present
                $table = trim($table, '`');
                $column = trim($column, '`');
            } else {
                $table = $this->table;
                $column = trim($field, '`');
            }

            // Only MySQL supports this level of collation detection
            if ($this->getDriver() !== 'mysql') {
                // Default to case-sensitive for other drivers
                return true;
            }

            $stmt = $this->pdo->prepare("
            SELECT COLLATION_NAME
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = ?
            AND COLUMN_NAME = ?
        ");

            if ($stmt === false) {
                // Fallback if prepare fails
                return true;
            }

            $stmt->execute([$table, $column]);
            $result = $stmt->fetch(\PDO::FETCH_ASSOC);

            if ($result && isset($result['COLLATION_NAME'])) {
                $collation = $result['COLLATION_NAME'];

                // _cs = case-sensitive, _ci = case-insensitive
                return str_ends_with($collation, '_cs');
            }

            return true;
        } catch (\Exception $e) {
            return true;
        }
    }

    /**
     * Convert LIKE pattern to SQLite GLOB pattern for case-sensitive search
     *
     * @param string $likePattern
     * @return string
     */
    protected function convertLikeToGlob(string $likePattern): string
    {
        $globPattern = str_replace('%', '*', $likePattern);
        $globPattern = str_replace('_', '?', $globPattern);

        return $globPattern;
    }

    /**
     * Quote a column reference where it uses a reserved word
     *
     * @param string $column
     * @return string
     */
    protected function wrapColumn(string $column): string
    {
        return ReservedWords::quoteColumn($column, $this->getDriver());
    }

    /**
     * Quote a list of columns where they use reserved words
     *
     * @param array $columns
     * @return array
     */
    protected function wrapColumns(array $columns): array
    {
        $driver = $this->getDriver();

        return array_map(fn($column) => ReservedWords::quoteColumn((string) $column, $driver), $columns);
    }

    /**
     * Quote a table name where it uses a reserved word
     *
     * @param string $table
     * @return string
     */
    protected function wrapTable(string $table): string
    {
        return ReservedWords::quoteTable($table, $this->getDriver());
    }

    /**
     * Quote identifier based on database driver
     *
     * @param string $identifier
     * @return string
     */
    public function quoteIdentifier(string $identifier): string
    {
        $quoteChar = $this->getDriver() === 'pgsql' ? '"' : '`';

        if (strpos($identifier, '.') !== false) {
            $parts = explode('.', $identifier);
            return implode('.', array_map(fn($part) => "{$quoteChar}{$part}{$quoteChar}", $parts));
        }

        return "{$quoteChar}{$identifier}{$quoteChar}";
    }
}
