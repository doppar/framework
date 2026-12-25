<?php

namespace Phaseolies\Database\Entity\Query;

use PDO;

trait InteractsWithUnions
{
    /**
     * The queries whose combined rows this query reads instead of its table
     *
     * @var array<int, array{query: BaseBuilder, all: bool}>
     */
    protected array $unions = [];

    /**
     * Add the rows of another query, leaving out duplicates
     *
     * @param BaseBuilder $query
     * @return static
     */
    public function union(BaseBuilder $query): self
    {
        return $this->addUnion($query, false);
    }

    /**
     * Add the rows of another query, keeping duplicates
     *
     * @param BaseBuilder $query
     * @return static
     */
    public function unionAll(BaseBuilder $query): self
    {
        return $this->addUnion($query, true);
    }

    /**
     * Add a query to the union
     *
     * @param BaseBuilder $query
     * @param bool $all
     * @return static
     */
    private function addUnion(BaseBuilder $query, bool $all): self
    {
        $query = $this->adoptSubquery($query);

        if ($this->unions === [] || $this->hasClausesOnUnion()) {
            $this->becomeUnion();
        }

        $this->unions[] = ['query' => $query, 'all' => $all];

        return $this;
    }

    /**
     * Check if the query does more than combining rows, which another union must not undo
     *
     * @return bool
     */
    protected function hasClausesOnUnion(): bool
    {
        return $this->fields !== ['*'] || $this->conditions !== [] || $this->joins !== [] || $this->groupBy !== []
            || $this->having !== [] || $this->orderBy !== [] || $this->limit !== null || $this->offset !== null
            || $this->lock !== null;
    }

    /**
     * Turn the query built so far into the first one of a union
     *
     * @return void
     */
    protected function becomeUnion(): void
    {
        $first = $this->newSubquery();
        $segments = explode('.', $this->tableReference());

        if (count($segments) > 1) {
            $this->table .= ' as ' . end($segments);
        }

        $this->reset();
        $this->unions = [['query' => $first, 'all' => false]];
    }

    /**
     * Compile what the query reads its rows from
     *
     * @return string
     * @throws \LogicException
     */
    protected function compileSource(): string
    {
        if ($this->unions === []) {
            return $this->wrapTable($this->table);
        }

        if ($this->lock !== null) {
            throw new \LogicException('Cannot lock the rows of a union. Call hold() or freeze() on the queries it combines.');
        }

        $sql = '';

        foreach ($this->unions as ['query' => $query, 'all' => $all]) {
            $sql .= $sql === '' ? '' : ($all ? ' UNION ALL ' : ' UNION ');
            $sql .= $query->compileUnionMember();
        }

        return "({$sql}) AS {$this->wrapTable($this->tableReference())}";
    }

    /**
     * Compile the query as a part of a union, where only a derived table keeps its own order, limit and lock
     *
     * @return string
     */
    private function compileUnionMember(): string
    {
        $sql = $this->toSql();

        return $this->orderBy === [] && $this->limit === null && $this->offset === null && $this->lock === null
            ? $sql
            : "SELECT * FROM ({$sql}) AS doppar_union";
    }

    /**
     * Get the bindings of the queries in the union
     *
     * @return array
     */
    protected function getUnionBindings(): array
    {
        $bindings = [];

        foreach ($this->unions as $union) {
            array_push($bindings, ...$union['query']->getSelectBindings());
        }

        return $bindings;
    }

    /**
     * Get the PostgreSQL type of every column the union returns
     *
     * @return array<string, string>
     */
    private function unionColumnTypes(): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM {$this->compileSource()} WHERE 1 = 0");
        $this->bindValuesInOrder($stmt, $this->getUnionBindings());
        $stmt->execute();

        $types = [];

        for ($index = 0; $index < $stmt->columnCount(); $index++) {
            $column = $stmt->getColumnMeta($index);
            $types[$column['name']] = $column['native_type'] ?? '';
        }

        return $types;
    }

    /**
     * Refuse an operation that needs the rows of one table
     *
     * @param string $operation
     * @return void
     * @throws \LogicException
     */
    protected function assertWithoutUnion(string $operation): void
    {
        if ($this->unions !== []) {
            throw new \LogicException("Cannot {$operation} with union(), because its rows come from several queries.");
        }
    }
}
