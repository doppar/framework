<?php

namespace Phaseolies\Database;

final class ReservedWords
{
    /**
     * Words each driver rejects as an unquoted column or table name.
     *
     * @var array<string, string>
     */
    private const WORDS = [
        'mysql' => '
            accessible add all alter analyze and as asc asensitive before between bigint binary blob both by
            call cascade case change char character check collate column condition constraint continue convert
            create cross cube cume_dist cursor database databases day_hour day_microsecond day_minute day_second
            dec decimal declare default delayed delete dense_rank desc describe deterministic distinct
            distinctrow div double drop dual each else elseif empty enclosed escaped except exists exit explain
            external fetch first_value float float4 float8 for force foreign from fulltext function generated
            get grant group grouping groups having high_priority hour_microsecond hour_minute hour_second if
            ignore in index infile inner inout insensitive insert int int1 int2 int3 int4 int8 integer intersect
            interval into io_after_gtids io_before_gtids is iterate join json_table key keys kill lag last_value
            lateral lead leading leave left library like limit linear lines load lock long longblob longtext
            loop low_priority manual master_bind master_ssl_verify_server_cert match maxvalue mediumblob
            mediumint mediumtext middleint minute_microsecond minute_second mod modifies natural
            no_write_to_binlog not nth_value ntile numeric of offset on optimize optimizer_costs option
            optionally or order out outer outfile over parallel partition percent_rank precision primary
            procedure purge qualify range rank read read_write reads real recursive references regexp release
            rename repeat replace require resignal restrict return returning revoke right rlike row row_number
            rows schema schemas second_microsecond select sensitive separator set show signal smallint spatial
            specific sql sql_big_result sql_buffer_result sql_cache sql_calc_found_rows sql_no_cache
            sql_small_result sqlexception sqlstate sqlwarning ssl starting stored straight_join system table
            tablesample terminated then tinyblob tinyint tinytext to trailing trigger undo union unique unlock
            unsigned update usage use using values varbinary varchar varcharacter varying virtual when where
            while window with write xor year_month zerofill
        ',
        'pgsql' => '
            all analyse analyze and any array as asc asymmetric authorization binary both case cast check
            collate collation column concurrently constraint create cross default deferrable desc distinct do
            else end except fetch for foreign freeze from full grant group having ilike in initially inner
            intersect into is isnull join lateral leading left like limit natural not notnull offset on only or
            order outer overlaps placing primary references returning right select similar some symmetric table
            tablesample then to trailing union unique user using variadic verbose when where window with
        ',
        'sqlite' => '
            add all alter and as autoincrement between case cast check collate commit constraint create default
            deferrable delete distinct drop else escape except exists foreign from group having in index insert
            intersect into is isnull join limit not nothing notnull on or order primary raise references
            returning select set table then to transaction union unique update using values when where
        ',
    ];

    /** @var array<string, array<string, int>> The words of each driver, keyed by word */
    private static array $lookup = [];

    /**
     * Determine if a word must be quoted to be used as a name
     *
     * @param string $word
     * @param string $driver
     * @return bool
     */
    public static function contains(string $word, string $driver): bool
    {
        self::$lookup[$driver] ??= array_flip(
            preg_split('/\s+/', self::WORDS[$driver] ?? '', -1, PREG_SPLIT_NO_EMPTY)
        );

        return isset(self::$lookup[$driver][strtolower($word)]);
    }

    /**
     * Quote the reserved words of a column reference
     *
     * @param string $identifier
     * @param string $driver
     * @return string
     */
    public static function quoteColumn(string $identifier, string $driver): string
    {
        if (!preg_match('/^(?:(\w+(?:\.\w+)*)\.)?(\w+|\*)(?:(\s+as\s+)(\w+))?\z/i', $identifier, $parts)) {
            return $identifier;
        }

        // PostgreSQL folds unquoted names to lowercase, so a quoted one has to match
        $fold = fn(string $name): string => $driver === 'pgsql' ? strtolower($name) : $name;

        $sql = $parts[1] === '' ? '' : self::quoteTable($parts[1], $driver) . '.';
        $sql .= self::quoteWord($parts[2], $driver, $fold);

        return isset($parts[4]) ? $sql . $parts[3] . self::quoteWord($parts[4], $driver, $fold) : $sql;
    }

    /**
     * Quote the reserved words of a table name
     *
     * @param string $table
     * @param string $driver
     * @return string
     */
    public static function quoteTable(string $table, string $driver): string
    {
        if (!preg_match('/^(\w+(?:\.\w+)*)(?:(\s+(?:as\s+)?)(\w+))?\z/i', trim($table), $parts)) {
            return $table;
        }

        $sql = implode('.', array_map(
            fn(string $name): string => self::quoteWord($name, $driver),
            explode('.', $parts[1])
        ));

        return isset($parts[3]) ? $sql . $parts[2] . self::quoteWord($parts[3], $driver) : $sql;
    }

    /**
     * Quote a single name when it is a reserved word
     *
     * @param string $name
     * @param string $driver
     * @param callable|null $fold
     * @return string
     */
    private static function quoteWord(string $name, string $driver, ?callable $fold = null): string
    {
        if (!self::contains($name, $driver)) {
            return $name;
        }

        $quote = $driver === 'pgsql' ? '"' : '`';

        return $quote . ($fold ? $fold($name) : $name) . $quote;
    }
}
