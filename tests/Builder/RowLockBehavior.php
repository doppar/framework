<?php

namespace Tests\Unit\Builder;

use PDO;
use PDOException;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Entity\Query\Builder as QueryBuilder;
use Tests\Support\Database\ModelQueryDriverTestCase;

class RowLockDriverAccount extends Model
{
    protected $table = 'dpr_lock_accounts';
    protected $connection = 'default';
    protected $timeStamps = false;
    protected $creatable = ['owner', 'balance'];
}

/**
 * hold() and freeze() against a real server, checked from a second
 * connection. Shared by the MySQL and PostgreSQL suites.
 *
 * Every object this creates is prefixed `dpr_lock_`, so pointing the opt-in
 * driver suites at a database that holds other data never touches it.
 */
abstract class RowLockDriverTestCase extends ModelQueryDriverTestCase
{
    protected const ACCOUNTS = 'dpr_lock_accounts';

    protected function tableDefinitions(): array
    {
        return [
            self::ACCOUNTS => [
                ['name' => 'id', 'type' => 'id'],
                ['name' => 'owner', 'type' => 'string'],
                ['name' => 'balance', 'type' => 'integer'],
            ],
        ];
    }

    protected function seedData(): array
    {
        return [
            self::ACCOUNTS => [
                ['id' => 1, 'owner' => 'ann', 'balance' => 100],
                ['id' => 2, 'owner' => 'bob', 'balance' => 200],
                ['id' => 3, 'owner' => 'cid', 'balance' => 300],
                ['id' => 4, 'owner' => 'dee', 'balance' => 400],
            ],
        ];
    }

    /**
     * Run the callback inside a transaction on the main connection, rolling
     * back afterwards so no lock outlives the test.
     */
    private function inTransaction(callable $callback): void
    {
        $this->pdo->beginTransaction();

        try {
            $callback();
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    /**
     * Whether a second connection is refused the given lock on the row.
     *
     * PostgreSQL probes with NOWAIT. MySQL 5.7 has no NOWAIT, so the probe
     * waits out the shortest lock wait timeout instead. Any error other than
     * a lock failure is rethrown, so a broken probe never reads as a lock.
     */
    private function isLocked(PDO $other, int $id, string $mode = 'UPDATE'): bool
    {
        $isPgsql = static::driverName() === 'pgsql';

        $clause = match (true) {
            $mode === 'UPDATE' => 'FOR UPDATE',
            $isPgsql => 'FOR SHARE',
            default => 'LOCK IN SHARE MODE',
        };

        $sql = sprintf(
            'SELECT %s FROM %s WHERE %s = ? %s%s',
            $this->quoteIdentifier('id'),
            $this->quoteIdentifier(self::ACCOUNTS),
            $this->quoteIdentifier('id'),
            $clause,
            $isPgsql ? ' NOWAIT' : ''
        );

        if (!$isPgsql) {
            $other->exec('SET SESSION innodb_lock_wait_timeout = 1');
        }

        $other->beginTransaction();

        try {
            $statement = $other->prepare($sql);
            $statement->execute([$id]);
            $statement->fetchAll();

            return false;
        } catch (PDOException $e) {
            $lockFailed = $isPgsql
                ? $e->getCode() === '55P03'
                : in_array((int) ($e->errorInfo[1] ?? 0), [1205, 3572], true);

            if (!$lockFailed) {
                throw $e;
            }

            return true;
        } finally {
            $other->rollBack();
        }
    }

    private function balance(PDO $connection, int $id): int
    {
        $statement = $connection->prepare(sprintf(
            'SELECT %s FROM %s WHERE %s = ?',
            $this->quoteIdentifier('balance'),
            $this->quoteIdentifier(self::ACCOUNTS),
            $this->quoteIdentifier('id')
        ));
        $statement->execute([$id]);

        return (int) $statement->fetchColumn();
    }

    public function testHoldLocksTheRowAgainstOtherLocks(): void
    {
        $other = $this->createDriverPdo();

        $this->inTransaction(function () use ($other) {
            $account = RowLockDriverAccount::query()->where('id', 1)->hold()->first();

            $this->assertSame('ann', $account->owner);
            $this->assertTrue($this->isLocked($other, 1, 'UPDATE'));
            $this->assertTrue($this->isLocked($other, 1, 'SHARE'));
        });

        $this->assertFalse($this->isLocked($other, 1, 'UPDATE'));
    }

    public function testHoldLocksOnlyTheMatchedRows(): void
    {
        $other = $this->createDriverPdo();

        $this->inTransaction(function () use ($other) {
            RowLockDriverAccount::query()->where('id', 1)->hold()->first();

            $this->assertTrue($this->isLocked($other, 1));
            $this->assertFalse($this->isLocked($other, 2));
        });
    }

    public function testFreezeLetsOthersReadButNotLockForUpdate(): void
    {
        $other = $this->createDriverPdo();

        $this->inTransaction(function () use ($other) {
            $accounts = RowLockDriverAccount::query()->whereIn('id', [1, 2])->freeze()->get();

            $this->assertCount(2, $accounts);
            $this->assertFalse($this->isLocked($other, 1, 'SHARE'));
            $this->assertTrue($this->isLocked($other, 1, 'UPDATE'));
            $this->assertTrue($this->isLocked($other, 2, 'UPDATE'));
            $this->assertFalse($this->isLocked($other, 3, 'UPDATE'));
        });
    }

    public function testHoldBlocksAConcurrentUpdate(): void
    {
        $other = $this->createDriverPdo();
        $other->exec(static::driverName() === 'pgsql'
            ? "SET lock_timeout = '200ms'"
            : 'SET SESSION innodb_lock_wait_timeout = 1');

        $update = sprintf(
            'UPDATE %s SET %s = 0 WHERE %s = 1',
            $this->quoteIdentifier(self::ACCOUNTS),
            $this->quoteIdentifier('balance'),
            $this->quoteIdentifier('id')
        );

        $this->inTransaction(function () use ($other, $update) {
            RowLockDriverAccount::query()->where('id', 1)->hold()->first();

            try {
                $other->exec($update);
                $this->fail('The update ran while the row was held.');
            } catch (PDOException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        });

        $this->assertSame(1, $other->exec($update));
    }

    public function testLockIsReleasedWhenTheTransactionCommits(): void
    {
        $other = $this->createDriverPdo();

        $this->pdo->beginTransaction();

        $account = RowLockDriverAccount::query()->where('id', 2)->hold()->first();
        $account->balance = $account->balance - 50;
        $account->save();

        $this->assertTrue($this->isLocked($other, 2));

        $this->pdo->commit();

        $this->assertFalse($this->isLocked($other, 2));
        $this->assertSame(150, $this->balance($other, 2));
    }

    public function testHoldOutsideATransactionKeepsNoLock(): void
    {
        $other = $this->createDriverPdo();

        RowLockDriverAccount::query()->where('id', 1)->hold()->first();

        $this->assertFalse($this->isLocked($other, 1));
    }

    public function testPaginateLocksOnlyThePageRows(): void
    {
        $other = $this->createDriverPdo();

        $this->inTransaction(function () use ($other) {
            $page = RowLockDriverAccount::query()->orderBy('id')->hold()->paginate(2);

            $this->assertSame(4, $page['total']);
            $this->assertSame([1, 2], array_map(fn($account) => (int) $account->id, $page['data']));
            $this->assertTrue($this->isLocked($other, 1));
            $this->assertTrue($this->isLocked($other, 2));
            $this->assertFalse($this->isLocked($other, 4));
        });
    }

    public function testQueryBuilderHoldAndFreeze(): void
    {
        $other = $this->createDriverPdo();

        $this->inTransaction(function () use ($other) {
            $row = (new QueryBuilder($this->pdo, self::ACCOUNTS))->where('id', 3)->hold()->first();

            $this->assertSame('cid', is_array($row) ? $row['owner'] : $row->owner);
            $this->assertTrue($this->isLocked($other, 3, 'SHARE'));
        });

        $this->inTransaction(function () use ($other) {
            (new QueryBuilder($this->pdo, self::ACCOUNTS))->where('id', 3)->freeze()->get();

            $this->assertFalse($this->isLocked($other, 3, 'SHARE'));
            $this->assertTrue($this->isLocked($other, 3, 'UPDATE'));
        });
    }

    public function testModelForwardsHoldAndFreeze(): void
    {
        $other = $this->createDriverPdo();

        $this->inTransaction(function () use ($other) {
            RowLockDriverAccount::hold()->where('id', 4)->first();

            $this->assertTrue($this->isLocked($other, 4));
        });

        $this->inTransaction(function () use ($other) {
            RowLockDriverAccount::freeze()->where('id', 4)->first();

            $this->assertTrue($this->isLocked($other, 4, 'UPDATE'));
            $this->assertFalse($this->isLocked($other, 4, 'SHARE'));
        });
    }
}
