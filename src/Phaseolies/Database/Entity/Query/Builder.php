<?php

namespace Phaseolies\Database\Entity\Query;

use PDO;
use PDOException;
use Phaseolies\Support\Collection;

class Builder extends BaseBuilder
{
    /**
     * @param PDO $pdo
     * @param string $table
     */
    public function __construct(PDO $pdo, string $table)
    {
        $this->pdo = $pdo;
        $this->table = $table;
    }

    /**
     * Execute the query and return a collection of rows.
     *
     * @return Collection
     */
    public function get(): Collection
    {
        return new Collection('array', iterator_to_array($this->fetchRows(), false));
    }

    /**
     * Execute the query and return the first row.
     *
     * @return mixed
     * @throws PDOException
     */
    public function first()
    {
        $row = $this->fetchFirstRow();

        return $row === null ? null : new Collection('array', $row);
    }

    /**
     * Paginate the query results.
     *
     * @param int $perPage
     * @return array
     */
    public function paginate(int $perPage): array
    {
        return $this->paginateQuery($perPage);
    }

    /**
     * Paginate the query results without counting them.
     *
     * @param int $perPage
     * @return array
     */
    public function browse(int $perPage = 15): array
    {
        return $this->browseQuery($perPage);
    }
}
