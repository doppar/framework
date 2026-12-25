<?php

namespace Phaseolies\Database\Entity\Query;

trait Debuggable
{
    /**
     * @var array Query execution metrics storage
     */
    protected array $queryMetrics = [];

    /**
     * Get all collected query metrics
     *
     * @return array
     */
    public function getQueryMetrics(): array
    {
        return $this->queryMetrics;
    }

    /**
     * Clear collected query metrics
     *
     * @return void
     */
    public function clearQueryMetrics(): void
    {
        $this->queryMetrics = [];
    }

    /**
     * Get the last executed query metrics
     *
     * @return array|null
     */
    public function getLastQueryMetrics(): ?array
    {
        return end($this->queryMetrics) ?: null;
    }

    /**
     * Dump the SQL query that would be executed
     *
     * @param bool $withBindings
     * @return self
     */
    public function dumpSql(bool $withBindings = false): self
    {
        $sql = $this->toSql();

        if ($withBindings) {
            $bindings = array_map($this->normalizeBinding(...), array_values($this->getBindings()));

            $sql = preg_replace_callback('/\?/', function (array $match) use (&$bindings) {
                if ($bindings === []) {
                    return $match[0];
                }

                $binding = array_shift($bindings);

                return match (true) {
                    $binding === null => 'NULL',
                    is_bool($binding) => $binding ? 'TRUE' : 'FALSE',
                    is_numeric($binding) => (string) $binding,
                    default => "'" . str_replace("'", "''", (string) $binding) . "'",
                };
            }, $sql);
        }

        dump($sql);

        return $this;
    }

    /**
     * dd the SQL query that would be executed
     *
     * @param bool $withBindings
     * @return never
     */
    public function ddSql(bool $withBindings = false): never
    {
        $this->dumpSql($withBindings);

        exit(1);
    }

    /**
     * Get the bindings for the current query
     *
     * @return array
     */
    protected function getBindings(): array
    {
        return $this->getSelectBindings();
    }

    /**
     * Debug the current query without executing it
     *
     * @return array
     */
    public function debug(): array
    {
        return [
            'sql' => $this->toSql(),
            'bindings' => $this->getBindings(),
            'select' => $this->fields,
            'where' => $this->conditions,
            'order' => $this->orderBy,
            'group' => $this->groupBy,
            'having' => $this->having,
            'limit' => $this->limit,
            'offset' => $this->offset,
            'joins' => $this->joins,
            'union' => $this->unions,
            'eager_load' => $this->eagerLoad,
        ];
    }

    /**
     * Get the estimated query execution plan (EXPLAIN)
     *
     * @return array
     */
    public function explain(): array
    {
        $explainSql = 'EXPLAIN ' . $this->toSql();
        $stmt = $this->pdo->prepare($explainSql);
        $this->bindValues($stmt);
        $stmt->execute();

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
}
