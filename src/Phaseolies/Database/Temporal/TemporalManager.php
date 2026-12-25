<?php

namespace Phaseolies\Database\Temporal;

use PDO;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Temporal\Attributes\Temporal;

class TemporalManager
{
    /**
     * Cache of resolved #[Temporal] attribute instances, keyed by class name
     *
     * @var array<string, Temporal|null>
     */
    private static array $cache = [];

    /**
     * Per-process cache of history table column existence checks
     *
     * @var \WeakMap<PDO, array<string, bool>>|null
     */
    private static ?\WeakMap $columnCache = null;

    /**
     * Determine whether the given model class carries #[Temporal].
     *
     * @param string $class
     * @return bool
     */
    public static function isTemporal(string $class): bool
    {
        return self::getAttribute($class) !== null;
    }

    /**
     * Return the resolved #[Temporal] instance for a class, or null.
     *
     * @param string $class
     * @return Temporal|null
     */
    public static function getAttribute(string $class): ?Temporal
    {
        if (!array_key_exists($class, self::$cache)) {
            $ref   = new \ReflectionClass($class);
            $attrs = $ref->getAttributes(Temporal::class);
            self::$cache[$class] = $attrs ? $attrs[0]->newInstance() : null;
        }

        return self::$cache[$class];
    }

    /**
     * Return the history table name for the given base table and model class.
     *
     * @param string $table
     * @param string $class
     * @return string
     */
    public static function historyTable(string $table, string $class): string
    {
        $attr   = self::getAttribute($class);
        $suffix = $attr?->suffix ?? '_history';

        return $table . $suffix;
    }

    /**
     * Determine whether the given model class supports named branches.
     *
     * @param string $class
     * @return bool
     */
    public static function isBranchable(string $class): bool
    {
        $attribute = self::getAttribute($class);
        return $attribute !== null && $attribute->branches;
    }

    /**
     * Guard a branch argument against classes that were not configured for branching.
     *
     * @param string $class
     * @param string $branch
     * @return void
     *
     * @throws \RuntimeException
     */
    public static function assertBranchSupported(string $class, string $branch): void
    {
        self::validateBranchName($branch);

        if ($branch !== 'main' && !self::isBranchable($class)) {
            throw new \RuntimeException(
                $class . ' does not support branches. Add #[Temporal(branches: true)] to enable them.'
            );
        }
    }

    /**
     * Validate branch names consistently with the persisted column.
     *
     * @param string $branch
     * @return void
     *
     * @throws \InvalidArgumentException
     */
    public static function validateBranchName(string $branch): void
    {
        if (strlen($branch) > 50 || !preg_match('/^[a-z0-9_-]+$/', $branch)) {
            throw new \InvalidArgumentException('Branch names must be 1-50 lowercase characters using letters, numbers, _ or -.');
        }
    }

    /**
     * Ensure branch-enabled models have completed migrate:temporal.
     *
     * @param PDO $pdo
     * @param string $historyTable
     * @param string $driver
     * @return void
     *
     * @throws \RuntimeException
     */
    public static function assertBranchColumn(PDO $pdo, string $historyTable, string $driver): void
    {
        if (!self::hasBranchColumn($pdo, $historyTable, $driver)) {
            throw new \RuntimeException("Temporal branch column is missing from {$historyTable}; run migrate:temporal.");
        }
    }

    /**
     * Snapshot the model's current state into the history table.
     *
     * @param Model $model
     * @param string $action
     * @param string $branch
     * @return void
     */
    public static function snapshot(Model $model, string $action, string $branch = 'main'): void
    {
        $pdo          = $model->getConnection();
        $historyTable = self::historyTable($model->getTable(), get_class($model));

        $recordId = $model->getKey();
        if ($recordId === null && $action === 'created') {
            $recordId = (int) $pdo->lastInsertId() ?: null;
        }

        $snapshot = $model->onlyColumnAttributes($model->storedAttributes());
        if (!isset($snapshot[$model->getPrimaryKey()]) && $recordId !== null) {
            $snapshot[$model->getPrimaryKey()] = $recordId;
        }

        // For updates, record which columns changed
        $changedCols = null;
        if ($action === 'updated') {
            $dirty = $model->getDirtyAttributes();
            unset($dirty['updated_at']);
            $changedCols = !empty($dirty) ? json_encode(array_keys($dirty)) : null;
        }

        $driver    = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $validFrom = self::nowMicro($driver);

        $data = [
            'record_id'    => $recordId,
            'action'       => $action,
            'valid_from'   => $validFrom,
            'snapshot'     => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'changed_cols' => $changedCols,
        ];

        $attr = self::getAttribute(get_class($model));
        if ($attr?->trackActor && self::hasActorColumn($pdo, $historyTable, $driver)) {
            $data['actor'] = self::resolveActor();
        }

        if ($attr !== null && $attr->branches) {
            if (self::hasBranchColumn($pdo, $historyTable, $driver)) {
                $data['branch'] = $branch;
            } elseif ($branch !== 'main') {
                self::assertBranchColumn($pdo, $historyTable, $driver);
            }
        }

        self::insertHistory($pdo, $historyTable, $data);
    }

    /**
     * Snapshot an already-resolved attribute array as a new branch entry.
     *
     * Used to fork a branch from a point-in-time snapshot of the main
     * timeline without disturbing the record's own history.
     *
     * @param Model $model
     * @param array $snapshot
     * @param string $branch
     * @return void
     */
    public static function snapshotBranch(Model $model, array $snapshot, string $branch): void
    {
        $pdo          = $model->getConnection();
        $historyTable = self::historyTable($model->getTable(), get_class($model));
        $driver       = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        self::assertBranchColumn($pdo, $historyTable, $driver);

        $stmt = $pdo->prepare("SELECT 1 FROM {$historyTable} WHERE record_id = ? AND branch = ? LIMIT 1");
        $stmt->execute([$model->getKey(), $branch]);
        if ($stmt->fetchColumn()) {
            throw new \RuntimeException("Branch '{$branch}' already exists for this record.");
        }

        $data = [
            'record_id'    => $model->getKey(),
            'action'       => 'branched',
            'valid_from'   => self::nowMicro($driver),
            'snapshot'     => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'changed_cols' => null,
            'branch'       => $branch,
        ];

        $attr = self::getAttribute(get_class($model));
        if ($attr?->trackActor && self::hasActorColumn($pdo, $historyTable, $driver)) {
            $data['actor'] = self::resolveActor();
        }

        self::insertHistory($pdo, $historyTable, $data);
    }

    /**
     * Append an edited proposed state to an existing branch without saving
     * the live record.
     *
     * @param Model $model
     * @param string $branch
     * @return void
     *
     * @throws \RuntimeException
     */
    public static function snapshotBranchVersion(Model $model, string $branch): void
    {
        $pdo = $model->getConnection();
        $table = self::historyTable($model->getTable(), get_class($model));
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        self::assertBranchColumn($pdo, $table, $driver);
        $exists = $pdo->prepare("SELECT 1 FROM {$table} WHERE record_id = ? AND branch = ? LIMIT 1");
        $exists->execute([$model->getKey(), $branch]);
        if (!$exists->fetchColumn()) {
            throw new \RuntimeException("Branch '{$branch}' does not exist for this record.");
        }
        self::snapshot($model, 'updated', $branch);
    }

    /**
     * Check whether the `actor` column exists in the given history table.
     *
     * @param PDO $pdo
     * @param string $historyTable
     * @param string $driver
     * @return bool
     */
    public static function hasActorColumn(PDO $pdo, string $historyTable, string $driver): bool
    {
        return self::hasColumn($pdo, $historyTable, 'actor', $driver);
    }

    /**
     * Check whether the `branch` column exists in the given history table.
     *
     * @param PDO $pdo
     * @param string $historyTable
     * @param string $driver
     * @return bool
     */
    public static function hasBranchColumn(PDO $pdo, string $historyTable, string $driver): bool
    {
        return self::hasColumn($pdo, $historyTable, 'branch', $driver);
    }

    /**
     * Check whether the given column exists in the given history table.
     *
     * @param PDO $pdo
     * @param string $historyTable
     * @param string $column
     * @param string $driver
     * @return bool
     */
    private static function hasColumn(PDO $pdo, string $historyTable, string $column, string $driver): bool
    {
        self::$columnCache ??= new \WeakMap();
        $connectionCache = self::$columnCache[$pdo] ?? [];
        $cacheKey = $historyTable . '.' . $column;

        if (!array_key_exists($cacheKey, $connectionCache)) {
            try {
                $exists = match ($driver) {
                    'pgsql' => (function () use ($pdo, $historyTable, $column): bool {
                        $stmt = $pdo->prepare(
                            "SELECT COUNT(*) FROM information_schema.columns
                             WHERE table_schema = current_schema() AND table_name = ? AND column_name = ?"
                        );
                        $stmt->execute([$historyTable, $column]);
                        return (bool) $stmt->fetchColumn();
                    })(),
                    'sqlite' => (function () use ($pdo, $historyTable, $column): bool {
                        $stmt = $pdo->query("PRAGMA table_info(\"{$historyTable}\")");
                        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $col) {
                            if ($col['name'] === $column) {
                                return true;
                            }
                        }
                        return false;
                    })(),
                    default => (function () use ($pdo, $historyTable, $column): bool {
                        $stmt = $pdo->prepare("SHOW COLUMNS FROM `{$historyTable}` LIKE ?");
                        $stmt->execute([$column]);
                        return $stmt->fetch() !== false;
                    })(),
                };
                $connectionCache[$cacheKey] = $exists;
                self::$columnCache[$pdo] = $connectionCache;
            } catch (\Throwable) {
                unset($connectionCache[$cacheKey]);
                self::$columnCache[$pdo] = $connectionCache;
            }
        }

        return $connectionCache[$cacheKey] ?? false;
    }

    /**
     * Insert a single row into the history table.
     *
     * @param PDO $pdo
     * @param string $table
     * @param array  $data
     * @return void
     */
    private static function insertHistory(PDO $pdo, string $table, array $data): void
    {
        $columns      = implode(', ', array_keys($data));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));

        $stmt = $pdo->prepare("INSERT INTO {$table} ({$columns}) VALUES ({$placeholders})");
        $stmt->execute(array_values($data));
    }

    /**
     * Normalize a user supplied point in time for comparison with `valid_from`.
     *
     * @param string $datetime
     * @param string $driver
     * @return string
     */
    public static function normalizeDateTime(string $datetime, string $driver): string
    {
        $datetime = trim($datetime);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $datetime)) {
            $datetime .= ' 23:59:59.999999';
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}$/', $datetime)) {
            $datetime .= ':59.999999';
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}$/', $datetime)) {
            $datetime .= '.999999';
        }

        $hasOffset = (bool) preg_match('/(Z|[+-]\d{2}(:?\d{2})?)$/i', $datetime);

        if ($driver === 'pgsql' && $hasOffset) {
            return $datetime;
        }

        try {
            $parsed = \Carbon\Carbon::parse($datetime);
        } catch (\Throwable $e) {
            if ($driver === 'pgsql') {
                return $datetime;
            }

            throw new \InvalidArgumentException("Invalid temporal datetime [{$datetime}].", 0, $e);
        }

        return $driver === 'pgsql'
            ? $parsed->format('Y-m-d H:i:s.uP')
            : $parsed->setTimezone(date_default_timezone_get())->format('Y-m-d H:i:s.u');
    }

    /**
     * Generate a high-resolution timestamp string for the current driver.
     *
     * @param string $driver
     * @return string
     */
    private static function nowMicro(string $driver): string
    {
        $now = \Carbon\Carbon::now();

        return match ($driver) {
            'pgsql'  => $now->format('Y-m-d H:i:s.uP'),
            'sqlite' => $now->format('Y-m-d H:i:s.u'),
            default  => $now->format('Y-m-d H:i:s.u'),
        };
    }

    /**
     * Try to resolve the currently authenticated user's identifier
     *
     * @return string|int|null
     */
    private static function resolveActor(): mixed
    {
        try {
            $user = auth()->user();
            return $user?->getKey();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Generate the CREATE TABLE SQL for the history table.
     *
     * @param string $historyTable
     * @param string $driver
     * @param bool $trackActor
     * @param bool $trackBranches
     * @return string[]
     */
    public static function createHistoryTableSql(
        string $historyTable,
        string $driver,
        bool $trackActor = false,
        bool $trackBranches = false
    ): array {
        $actorCol  = $trackActor ? self::actorColumnSql($driver) : '';
        $branchCol = $trackBranches ? self::branchColumnSql($driver) : '';

        return match ($driver) {
            'pgsql'  => self::pgsqlDdl($historyTable, $actorCol, $branchCol, $trackBranches),
            'sqlite' => self::sqliteDdl($historyTable, $actorCol, $branchCol, $trackBranches),
            default  => self::mysqlDdl($historyTable, $actorCol, $branchCol, $trackBranches),
        };
    }

    /**
     * Generate the MySQL history table DDL.
     *
     * @param string $table
     * @param string $actorCol
     * @param string $branchCol
     * @param bool $trackBranches
     * @return array
     */
    private static function mysqlDdl(string $table, string $actorCol, string $branchCol, bool $trackBranches): array
    {
        $branchIndex = $trackBranches ? ",\n                INDEX `idx_branch` (`record_id`, `branch`, `valid_from`)" : '';

        return [
            "CREATE TABLE IF NOT EXISTS `{$table}` (
                `history_id`   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `record_id`    BIGINT UNSIGNED NOT NULL,
                `action`       VARCHAR(10)     NOT NULL,
                `valid_from`   DATETIME(6)     NOT NULL,
                `snapshot`     JSON            NOT NULL,
                `changed_cols` JSON                NULL,
                {$actorCol}
                {$branchCol}
                PRIMARY KEY (`history_id`),
                INDEX `idx_record_id`  (`record_id`),
                INDEX `idx_valid_from` (`valid_from`){$branchIndex}
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        ];
    }

    /**
     * Generate the PostgreSQL history table DDL.
     *
     * @param string $table
     * @param string $actorCol
     * @param string $branchCol
     * @param bool $trackBranches
     * @return array
     */
    private static function pgsqlDdl(string $table, string $actorCol, string $branchCol, bool $trackBranches): array
    {
        $stmts = [
            "CREATE TABLE IF NOT EXISTS \"{$table}\" (
                history_id   BIGSERIAL PRIMARY KEY,
                record_id    BIGINT       NOT NULL,
                action       VARCHAR(10)  NOT NULL,
                valid_from   TIMESTAMPTZ  NOT NULL,
                snapshot     JSONB        NOT NULL,
                changed_cols JSONB            NULL
                {$actorCol}{$branchCol}
            )",
            "CREATE INDEX IF NOT EXISTS \"idx_{$table}_record_id\"  ON \"{$table}\" (record_id)",
            "CREATE INDEX IF NOT EXISTS \"idx_{$table}_valid_from\" ON \"{$table}\" (valid_from)",
        ];

        if ($trackBranches) {
            $stmts[] = "CREATE INDEX IF NOT EXISTS \"idx_{$table}_branch\" ON \"{$table}\" (record_id, branch, valid_from)";
        }

        return $stmts;
    }

    /**
     * Generate the SQLite history table DDL.
     *
     * @param string $table
     * @param string $actorCol
     * @param string $branchCol
     * @param bool $trackBranches
     * @return array
     */
    private static function sqliteDdl(string $table, string $actorCol, string $branchCol, bool $trackBranches): array
    {
        $stmts = [
            "CREATE TABLE IF NOT EXISTS \"{$table}\" (
                history_id   INTEGER  PRIMARY KEY AUTOINCREMENT,
                record_id    INTEGER  NOT NULL,
                action       TEXT     NOT NULL,
                valid_from   TEXT     NOT NULL,
                snapshot     TEXT     NOT NULL,
                changed_cols TEXT         NULL
                {$actorCol}{$branchCol}
            )",
            "CREATE INDEX IF NOT EXISTS \"idx_{$table}_record_id\"  ON \"{$table}\" (record_id)",
            "CREATE INDEX IF NOT EXISTS \"idx_{$table}_valid_from\" ON \"{$table}\" (valid_from)",
        ];

        if ($trackBranches) {
            $stmts[] = "CREATE INDEX IF NOT EXISTS \"idx_{$table}_branch\" ON \"{$table}\" (record_id, branch, valid_from)";
        }

        return $stmts;
    }

    private static function actorColumnSql(string $driver): string
    {
        return match ($driver) {
            'pgsql'  => ",\n                actor VARCHAR(255) NULL",
            'sqlite' => ",\n                actor TEXT NULL",
            default  => "`actor` VARCHAR(255) NULL,",
        };
    }

    /**
     * Generate the branch column definition for the given driver.
     *
     * @param string $driver
     * @return string
     */
    private static function branchColumnSql(string $driver): string
    {
        return match ($driver) {
            'pgsql'  => ",\n                branch VARCHAR(50) NOT NULL DEFAULT 'main'",
            'sqlite' => ",\n                branch TEXT NOT NULL DEFAULT 'main'",
            default  => "`branch` VARCHAR(50) NOT NULL DEFAULT 'main',",
        };
    }

    /**
     * Reset the internal class attribute and column-existence caches. Useful in tests.
     *
     * @param string|null $class  When null, clears all entries.
     * @return void
     */
    public static function resetCache(?string $class = null): void
    {
        if ($class !== null) {
            unset(self::$cache[$class]);
        } else {
            self::$cache = [];
            self::$columnCache = null;
        }
    }
}
