<?php

namespace Phaseolies\Database;

use Phaseolies\Support\Collection;
use Phaseolies\Database\Query\RawExpression;
use Phaseolies\Database\Query\Builder;
use Phaseolies\Database\Entity\Query\Builder as QueryBuilder;
use Phaseolies\Database\Procedure\ProcedureResult;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Connectors\ConnectionFactory;
use PDOException;
use PDO;
use Phaseolies\Database\Entity\Query\Grammar;

class Database
{
    use Grammar {
        getTableColumnsSql as protected grammarGetTableColumnsSql;
        processTableColumnsResult as protected grammarProcessTableColumnsResult;
    }

    /**
     * The active PDO connections
     *
     * @var array
     */
    protected static $connections = [];

    /**
     * The transaction level counters for each connection
     *
     * @var array
     */
    protected static $transactions = [];

    /**
     * Signals waiting for a transaction to settle, per connection and nesting level
     *
     * @var array<string, array<int, array<int, array{0: \Phaseolies\Signals\Contracts\SignalBusInterface, 1: object}>>>
     */
    protected static $pendingSignals = [];

    /**
     * The driver instances for each connection
     *
     * @var array<string, \Phaseolies\Database\Contracts\Driver\DriverInterface>
     */
    protected static $drivers = [];

    /**
     * Statements captured while pretending, or null when running for real
     *
     * @var array<int, array{sql: string, bindings: array}>|null
     */
    protected static ?array $pretendLog = null;

    /**
     * The connection name for this instance
     */
    protected ?string $connection;

    /**
     * Create a new database manager instance
     *
     * @param string|null $connection
     */
    public function __construct(?string $connection = null)
    {
        $this->connection = $connection;
    }

    /**
     * Get the SQL query to retrieve table column information
     *
     * @param string $tableName
     * @return string
     */
    public function getTableColumnsSql(string $tableName): string
    {
        return $this->grammarGetTableColumnsSql($tableName);
    }

    /**
     * Process the result to extract column names based on driver
     *
     * @param array $result
     * @return array
     */
    public function processTableColumnsResult(array $result): array
    {
        return $this->grammarProcessTableColumnsResult($result);
    }

    /**
     * Get the driver name for the current connection
     *
     * @return string
     */
    public function getDriver(): string
    {
        return $this->getPdo()->getAttribute(\PDO::ATTR_DRIVER_NAME);
    }

    /**
     * Get a PDO instance for the specified connection
     *
     * @param string|null $connection
     * @return PDO
     * @throws \RuntimeException
     * @throws \PDOException
     */
    public static function getPdoInstance(?string $connection = null): PDO
    {
        $connection = $connection ?: config('database.default');

        if (!isset(static::$connections[$connection])) {
            $config = config("database.connections.{$connection}");

            if (empty($config)) {
                throw new \RuntimeException("Database connection [{$connection}] not configured.");
            }

            try {
                // Create and store the driver instance
                $driver = ConnectionFactory::createDriver($config);
                static::$drivers[$connection] = $driver;

                // Create the connection using the driver
                static::$connections[$connection] = $driver->connect($config);
            } catch (PDOException $e) {
                throw new \PDOException(
                    "Failed to connect to database [{$connection}]: " . $e->getMessage(),
                    (int) $e->getCode(),
                    $e
                );
            } catch (\RuntimeException $e) {
                throw new \RuntimeException(
                    "Database connection error [{$connection}]: " . $e->getMessage(),
                    (int) $e->getCode(),
                    $e
                );
            }
        }

        return static::$connections[$connection];
    }

    /**
     * Get the PDO instance for this connection
     *
     * @return PDO
     */
    protected function getPdo(): PDO
    {
        return static::getPdoInstance($this->connection);
    }

    /**
     * Get the driver instance for a connection
     *
     * @param string|null $connection
     * @return \Phaseolies\Database\Contracts\Driver\DriverInterface
     */
    protected static function getDriverInstance(?string $connection = null)
    {
        $connection = $connection ?: config('database.default');

        if (!isset(static::$drivers[$connection])) {
            static::getPdoInstance($connection);
        }

        return static::$drivers[$connection];
    }

    /**
     * Begin a transaction on the specified connection
     *
     * @throws PDOException
     * @return void
     */
    public function beginTransaction(): void
    {
        $pdo = $this->getPdo();
        $connection = $this->connection ?? config('database.default');

        if (!isset(static::$transactions[$connection])) {
            static::$transactions[$connection] = 0;
        }

        if (static::$transactions[$connection] === 0) {
            $pdo->beginTransaction();
        } else {
            $pdo->exec("SAVEPOINT trans" . (static::$transactions[$connection] + 1));
        }

        static::$transactions[$connection]++;
    }

    /**
     * Commit a transaction on the specified connection
     *
     * @return void
     * @throws PDOException
     */
    public function commit(): void
    {
        $pdo = $this->getPdo();
        $connection = $this->connection ?? config('database.default');
        $level = static::$transactions[$connection] ?? 0;

        if ($level === 1) {
            try {
                $pdo->commit();
            } catch (\Throwable $e) {
                if (!$pdo->inTransaction()) {
                    static::$transactions[$connection] = 0;
                    static::discardSignals($connection, $level);
                }

                throw $e;
            }
        }

        static::$transactions[$connection] = max(0, $level - 1);

        static::settleSignals($connection, $level);
    }

    /**
     * Rollback a transaction on the specified connection
     *
     * @return void
     * @throws PDOException
     */
    public function rollBack(): void
    {
        $pdo = $this->getPdo();
        $connection = $this->connection ?? config('database.default');
        $level = static::$transactions[$connection] ?? 0;

        // Dropped first, so a rollback that itself fails can never leak them.
        static::discardSignals($connection, $level);

        if ($level === 0) {
            return;
        }

        static::$transactions[$connection] = $level - 1;

        if ($level === 1) {
            $pdo->rollBack();
        } else {
            $pdo->exec("ROLLBACK TO SAVEPOINT trans" . $level);
        }
    }

    /**
     * Hold a signal until the open transaction on a connection settles
     *
     * @param \Phaseolies\Signals\Contracts\SignalBusInterface $bus
     * @param object $signal
     * @param string|null $connection
     * @return bool
     */
    public static function stageSignal(\Phaseolies\Signals\Contracts\SignalBusInterface $bus, object $signal, ?string $connection = null): bool
    {
        $connection = $connection ?: config('database.default');
        $level = static::$transactions[$connection] ?? 0;

        if ($level === 0) {
            return false;
        }

        static::$pendingSignals[$connection][$level][] = [$bus, $signal];

        return true;
    }

    /**
     * Hand the signals of a committed level to the parent, or deliver them at the outermost level
     *
     * @param string $connection
     * @param int $level
     * @return void
     */
    protected static function settleSignals(string $connection, int $level): void
    {
        $signals = static::$pendingSignals[$connection][$level] ?? null;

        if ($signals === null) {
            return;
        }

        unset(static::$pendingSignals[$connection][$level]);

        if ($level > 1) {
            static::$pendingSignals[$connection][$level - 1] = array_merge(
                static::$pendingSignals[$connection][$level - 1] ?? [],
                $signals
            );

            return;
        }

        if (empty(static::$pendingSignals[$connection])) {
            unset(static::$pendingSignals[$connection]);
        }

        foreach ($signals as [$bus, $signal]) {
            $bus->settle($signal);
        }
    }

    /**
     * Drop the signals held by a level and every level inside it
     *
     * @param string $connection
     * @param int $level
     * @return void
     */
    protected static function discardSignals(string $connection, int $level): void
    {
        if (!isset(static::$pendingSignals[$connection])) {
            return;
        }

        foreach (array_keys(static::$pendingSignals[$connection]) as $held) {
            if ($held >= $level) {
                unset(static::$pendingSignals[$connection][$held]);
            }
        }

        if (empty(static::$pendingSignals[$connection])) {
            unset(static::$pendingSignals[$connection]);
        }
    }

    /**
     * Execute a Closure within a transaction
     *
     * @param \Closure $callback
     * @param int $attempts
     * @return mixed
     * @throws \Throwable
     */
    public function transaction(\Closure $callback, int $attempts = 1)
    {
        for ($currentAttempt = 1; $currentAttempt <= $attempts; $currentAttempt++) {
            $this->beginTransaction();

            try {
                $result = $callback();
                $this->commit();
                return $result;
            } catch (\Throwable $e) {
                $this->rollBack();

                if ($currentAttempt >= $attempts) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Get the transaction level for a connection
     *
     * @param string|null $connection
     * @return int
     */
    public static function transactionLevel(?string $connection = null): int
    {
        $connection = $connection ?: config('database.default');

        return static::$transactions[$connection] ?? 0;
    }

    /**
     * Get the column names for a given table
     *
     * @param string|null $table
     * @return array
     * @throws PDOException
     */
    public function getTableColumns(?string $table = null): array
    {
        if ($table === null) {
            throw new \InvalidArgumentException('Table name cannot be null');
        }

        try {
            $sql = $this->getTableColumnsSql($table);
            $stmt = $this->getPdo()->query($sql);
            $result = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return $this->processTableColumnsResult($result);
        } catch (PDOException $e) {
            throw new PDOException("Failed to get table columns: " . $e->getMessage());
        }
    }

    /**
     * Get the list of tables in the database
     *
     * @return array
     */
    public function getTables(): array
    {
        $sql = $this->getTablesSql();
        $stmt = $this->getPdo()->query($sql);

        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Check if a table exists, without a failed query that would abort a PostgreSQL transaction
     *
     * @param string $table
     * @return bool
     */
    public function tableExists(string $table): bool
    {
        $pdo = $this->getPdo();

        try {
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
                $stmt = $pdo->prepare("SELECT 1 FROM pg_class WHERE oid = to_regclass(?) AND relkind IN ('r', 'p', 'v', 'm', 'f')");
                $stmt->execute([$this->wrapTable($table)]);

                return $stmt->fetchColumn() !== false;
            }

            $result = $pdo->query("SELECT 1 FROM {$this->wrapTable($table)} LIMIT 1");

            return $result !== false;
        } catch (PDOException $e) {
            return false;
        }
    }

    /**
     * Get table name from model instance
     *
     * @param Model $model
     * @return string
     * @throws \InvalidArgumentException
     */
    public static function getTable(Model $model): string
    {
        return $model->getTable();
    }

    /**
     * Get the PDO instance of this connection
     *
     * @return PDO
     */
    public function getConnection(): PDO
    {
        return $this->getPdo();
    }

    /**
     * Execute a stored procedure with optional result flattening
     *
     * @param string $procedureName
     * @param array $params
     * @param array $outputParams
     * @return ProcedureResult
     * @throws PDOException
     */
    public function procedure(string $procedureName, array $params = [], array $outputParams = []): ProcedureResult
    {
        $pdo = $this->getPdo();

        $placeholders = implode(',', array_fill(0, count($params) + count($outputParams), '?'));
        $stmt = $pdo->prepare("CALL {$procedureName}({$placeholders})");

        $i = 1;
        foreach ($params as $param) {
            $stmt->bindValue($i++, $param);
        }

        foreach ($outputParams as &$param) {
            $stmt->bindParam($i++, $param, PDO::PARAM_INPUT_OUTPUT);
        }

        $stmt->setFetchMode(PDO::FETCH_ASSOC);
        $stmt->execute();

        $results = [];
        do {
            $results[] = $stmt->fetchAll();
        } while ($stmt->nextRowset());

        return new ProcedureResult($results);
    }

    /**
     * Execute a view and return results
     *
     * @param string $viewName
     * @param array $where
     * @param array $params
     * @return array
     * @throws PDOException
     * @throws \InvalidArgumentException
     */
    public function view(string $viewName, array $where = [], array $params = []): array
    {
        if (!static::isValidIdentifier($viewName)) {
            throw new \InvalidArgumentException("Invalid view name \"{$viewName}\".");
        }

        $pdo = $this->getPdo();
        $quote = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? '"' : '`';
        $quoteId = fn(string $id): string => $quote . str_replace('.', "{$quote}.{$quote}", $id) . $quote;

        $sql = "SELECT * FROM " . $quoteId($viewName);

        if (!empty($where)) {
            $conditions = [];
            foreach ($where as $column => $value) {
                $column = (string) $column;

                if (!static::isValidIdentifier($column, false)) {
                    throw new \InvalidArgumentException("Invalid column name \"{$column}\".");
                }

                $conditions[] = $quoteId($column) . " = :{$column}";
                $params[":{$column}"] = $value;
            }
            $sql .= " WHERE " . implode(' AND ', $conditions);
        }

        $stmt = $pdo->prepare($sql);
        $stmt->setFetchMode(PDO::FETCH_ASSOC);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * Execute a raw SQL query and return results as a Collection
     *
     * @param string $sql
     * @param array $params
     * @return \Phaseolies\Support\Collection
     * @throws PDOException
     */
    public function query(string $sql, array $params = []): Collection
    {
        try {
            $stmt = $this->getPdo()->prepare($sql);
            $stmt->setFetchMode(PDO::FETCH_ASSOC);
            $stmt->execute($params);

            return new \Phaseolies\Support\Collection('array', $stmt->fetchAll());
        } catch (PDOException $e) {
            throw new PDOException("Database error: " . $e->getMessage());
        }
    }

    /**
     * Execute a raw SQL query
     *
     * @param string $sql
     * @param array $params
     * @return \PDOStatement
     * @throws \PDOException
     */
    public function statement(string $sql, array $params = []): \PDOStatement
    {
        $stmt = $this->getPdo()->prepare($sql);
        $stmt->setFetchMode(PDO::FETCH_ASSOC);
        $stmt->execute($params);

        return $stmt;
    }

    /**
     * Execute a raw SQL statement (INSERT, UPDATE, DELETE)
     *
     * @param string $sql
     * @param array $params
     * @return int Number of affected rows
     * @throws PDOException
     */
    public function execute(string $sql, array $params = []): int
    {
        if (static::$pretendLog !== null) {
            static::$pretendLog[] = ['sql' => $sql, 'bindings' => $params];

            return 0;
        }

        $pdo = $this->getPdo();
        $driver = $this->getDriver();

        // PostgreSQL
        if ($driver === 'pgsql') {
            $statements = array_filter(array_map('trim', explode(';', $sql)));

            $rowCount = 0;
            foreach ($statements as $stmt) {
                if (!empty($stmt)) {
                    $statement = $pdo->prepare($stmt);
                    $statement->execute($params);
                    $rowCount += $statement->rowCount();
                }
            }
            return $rowCount;
        }

        // MySQL/SQLite
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->rowCount();
    }

    /**
     * Run the callback without executing any write statements, instead capturing them for inspection.
     *
     * @param \Closure $callback
     * @return array<int, array{sql: string, bindings: array}>
     */
    public static function pretend(\Closure $callback): array
    {
        $previous = static::$pretendLog;
        static::$pretendLog = [];

        try {
            $callback();

            return static::$pretendLog;
        } finally {
            static::$pretendLog = $previous;
        }
    }

    /**
     * Determine if statements are currently being captured instead of run
     *
     * @return bool
     */
    public static function isPretending(): bool
    {
        return static::$pretendLog !== null;
    }

    /**
     * Drop all tables in the database
     *
     * @return int Number of dropped tables
     * @throws PDOException
     */
    public function dropAllTables(): int
    {
        $driver = static::getDriverInstance($this->connection);

        return $driver->dropAllTables($this->getPdo());
    }

    /**
     * Disable foreign key constraints
     *
     * @return void
     */
    public function disableForeignKeyConstraints(): void
    {
        $driver = static::getDriverInstance($this->connection);

        $driver->disableForeignKeyConstraints($this->getPdo());
    }

    /**
     * Enable foreign key constraints
     *
     * @return void
     */
    public function enableForeignKeyConstraints(): void
    {
        $driver = static::getDriverInstance($this->connection);

        $driver->enableForeignKeyConstraints($this->getPdo());
    }

    /**
     * Create a raw SQL expression
     *
     * @param string $expression
     * @param array $bindings
     * @return RawExpression
     */
    public function sql(string $expression, array $bindings = []): RawExpression
    {
        return new RawExpression($expression, $bindings);
    }

    /**
     * Begin a fluent query against a database table
     *
     * @param string $table
     * @return Builder
     */
    public function table(string $table): Builder
    {
        $driver = self::getDriverInstance($this->connection);

        return new Builder($table, $this->getPdo(), $driver);
    }

    /**
     * Get a connection instance for the specified connection name
     *
     * @param string|null $name
     * @return self
     */
    public function connection(?string $name = null): self
    {
        return new static($name);
    }

    /**
     * Get the query builder instance
     *
     * @param string $table
     * @return QueryBuilder
     */
    public function bucket(string $table): QueryBuilder
    {
        return new QueryBuilder($this->getPdo(), $table);
    }

    /**
     * Disconnect from the database and clean up resources
     *
     * @param string|null $connection
     * @return bool
     */
    public function disconnect(?string $connection = null): bool
    {
        $connection = $connection ?: config('database.default');

        try {
            if (isset(static::$connections[$connection])) {
                static::$connections[$connection] = null;
                unset(static::$connections[$connection]);
            }

            if (isset(static::$drivers[$connection])) {
                static::$drivers[$connection] = null;
                unset(static::$drivers[$connection]);
            }

            if (isset(static::$transactions[$connection])) {
                static::$transactions[$connection] = 0;
            }

            unset(static::$pendingSignals[$connection]);

            return true;
        } catch (\Throwable $e) {
            if (function_exists('error_log')) {
                error("Failed to disconnect database connection [{$connection}]: " . $e->getMessage());
            }

            return false;
        }
    }

    /**
     * Reconnect to the database
     *
     * @param string|null $connection
     * @return PDO
     * @throws \RuntimeException
     */
    public function reconnect(?string $connection = null): PDO
    {
        $connection = $connection ?: config('database.default');

        $this->disconnect($connection);

        return static::getPdoInstance($connection);
    }

    /**
     * Check if connection is alive
     *
     * @param string|null $connection
     * @return bool
     */
    public function isConnected(?string $connection = null): bool
    {
        $connection = $connection ?: config('database.default');

        if (!isset(static::$connections[$connection])) {
            return false;
        }

        try {
            $stmt = static::$connections[$connection]->query('SELECT 1');
            return $stmt !== false;
        } catch (\PDOException $e) {
            return false;
        }
    }

    /**
     * Get a fresh database connection (new instance)
     *
     * @param string|null $connection
     * @return PDO
     */
    public function getFreshConnection(?string $connection = null): PDO
    {
        $connection = $connection ?: config('database.default');
        $config = config("database.connections.{$connection}");

        if (empty($config)) {
            throw new \RuntimeException("Database connection [{$connection}] not configured.");
        }

        $driver = ConnectionFactory::createDriver($config);

        return $driver->connect($config);
    }

    /**
     * Clean up all database connections
     *
     * @return void
     */
    public function cleanupAllConnections(): void
    {
        foreach (array_keys(static::$connections) as $connection) {
            $this->disconnect($connection);
        }

        // Clear all arrays
        static::$connections = [];
        static::$drivers = [];
        static::$transactions = [];
        static::$pendingSignals = [];
    }
}
