<?php

namespace Tests\Unit\Builder;

use PDO;
use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Builder as ModelBuilder;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Entity\Query\Builder as QueryBuilder;
use Phaseolies\DI\Container;
use Phaseolies\Http\Request;
use Phaseolies\Support\UrlGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\MockContainer;

class RowLockAccount extends Model
{
    protected $table = 'accounts';
    protected $connection = 'default';
    protected $timeStamps = false;
    protected $creatable = ['owner', 'balance'];
}

/**
 * Builders that report a chosen driver, so the lock clause of every driver
 * can be compiled against an in-memory SQLite connection.
 */
class RowLockModelBuilder extends ModelBuilder
{
    public string $driver = 'sqlite';

    /**
     * Shared with clones, so calls made on a copy are recorded too
     *
     * @var \ArrayObject<int, array{0: string, 1: string|null}>
     */
    public \ArrayObject $calls;

    public function getDriver(): string
    {
        return $this->driver;
    }

    public function count(string $column = '*'): int
    {
        $this->calls[] = ['count', $this->lock];

        return parent::count($column);
    }

    public function get(): \Phaseolies\Support\Collection
    {
        $this->calls[] = ['get', $this->lock];

        return parent::get();
    }
}

class RowLockQueryBuilder extends QueryBuilder
{
    public string $driver = 'sqlite';

    /**
     * Shared with clones, so calls made on a copy are recorded too
     *
     * @var \ArrayObject<int, array{0: string, 1: string|null}>
     */
    public \ArrayObject $calls;

    public function getDriver(): string
    {
        return $this->driver;
    }

    public function count(string $column = '*'): int
    {
        $this->calls[] = ['count', $this->lock];

        return parent::count($column);
    }

    public function get(): \Phaseolies\Support\Collection
    {
        $this->calls[] = ['get', $this->lock];

        return parent::get();
    }
}

/**
 * hold() locks the selected rows for update and freeze() locks them against
 * changes, using the clause of the current driver.
 */
class RowLockTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->pdo->exec('CREATE TABLE accounts (id INTEGER PRIMARY KEY, owner TEXT, balance INTEGER)');
        $this->pdo->exec("INSERT INTO accounts (id, owner, balance) VALUES
            (1, 'ann', 100),
            (2, 'bob', 200),
            (3, 'cid', 300),
            (4, 'dee', 400)");

        foreach (['connections' => ['default' => $this->pdo], 'transactions' => []] as $property => $value) {
            (new \ReflectionProperty(Database::class, $property))->setValue(null, $value);
        }

        $container = new MockContainer();
        Container::setInstance($container);
        $container->bind('request', fn() => new Request());
        $container->bind('url', fn() => new UrlGenerator());
    }

    protected function tearDown(): void
    {
        foreach (['connections', 'transactions'] as $property) {
            (new \ReflectionProperty(Database::class, $property))->setValue(null, []);
        }

        Container::forgetInstance();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function builders(): array
    {
        return [
            'query builder' => ['query'],
            'model builder' => ['model'],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    public static function driverClauses(): array
    {
        $cases = [];

        foreach (['query', 'model'] as $kind) {
            $cases["{$kind} mysql hold"] = [$kind, 'mysql', 'hold', ' FOR UPDATE'];
            $cases["{$kind} mysql freeze"] = [$kind, 'mysql', 'freeze', ' LOCK IN SHARE MODE'];
            $cases["{$kind} pgsql hold"] = [$kind, 'pgsql', 'hold', ' FOR UPDATE'];
            $cases["{$kind} pgsql freeze"] = [$kind, 'pgsql', 'freeze', ' FOR SHARE'];
        }

        return $cases;
    }

    private function builder(string $kind, string $driver = 'sqlite'): RowLockQueryBuilder|RowLockModelBuilder
    {
        $builder = $kind === 'query'
            ? new RowLockQueryBuilder($this->pdo, 'accounts')
            : new RowLockModelBuilder($this->pdo, 'accounts', RowLockAccount::class, 15);

        $builder->driver = $driver;
        $builder->calls = new \ArrayObject();

        return $builder;
    }

    #[DataProvider('driverClauses')]
    public function testLockClauseForDriver(string $kind, string $driver, string $method, string $clause): void
    {
        $sql = $this->builder($kind, $driver)->where('id', 1)->{$method}()->toSql();

        $this->assertStringEndsWith('WHERE id = ?' . $clause, $sql);
    }

    #[DataProvider('driverClauses')]
    public function testLockClauseComesAfterLimitAndOffset(string $kind, string $driver, string $method, string $clause): void
    {
        $sql = $this->builder($kind, $driver)
            ->{$method}()
            ->orderBy('id')
            ->limit(2)
            ->offset(1)
            ->toSql();

        $this->assertStringEndsWith('ORDER BY id ASC LIMIT 2 OFFSET 1' . $clause, $sql);
    }

    #[DataProvider('builders')]
    public function testSqliteAddsNoClause(string $kind): void
    {
        $plain = $this->builder($kind)->where('id', 1)->toSql();

        $this->assertSame($plain, $this->builder($kind)->where('id', 1)->hold()->toSql());
        $this->assertSame($plain, $this->builder($kind)->where('id', 1)->freeze()->toSql());
    }

    #[DataProvider('builders')]
    public function testNoLockByDefault(string $kind): void
    {
        $sql = $this->builder($kind, 'mysql')->where('id', 1)->toSql();

        $this->assertStringNotContainsString('FOR UPDATE', $sql);
        $this->assertStringNotContainsString('SHARE', $sql);
    }

    #[DataProvider('builders')]
    public function testLastLockWins(string $kind): void
    {
        $this->assertStringEndsWith(' FOR SHARE', $this->builder($kind, 'pgsql')->hold()->freeze()->toSql());
        $this->assertStringEndsWith(' FOR UPDATE', $this->builder($kind, 'pgsql')->freeze()->hold()->toSql());
    }

    #[DataProvider('builders')]
    public function testResetClearsTheLock(string $kind): void
    {
        $builder = $this->builder($kind, 'mysql')->hold();
        $builder->reset();

        $this->assertStringNotContainsString('FOR UPDATE', $builder->toSql());
    }

    #[DataProvider('builders')]
    public function testCloneKeepsTheLockWithoutSharingIt(string $kind): void
    {
        $builder = $this->builder($kind, 'mysql')->hold();
        $copy = clone $builder;
        $copy->freeze();

        $this->assertStringEndsWith(' FOR UPDATE', $builder->toSql());
        $this->assertStringEndsWith(' LOCK IN SHARE MODE', $copy->toSql());
    }

    #[DataProvider('builders')]
    public function testLockedQueriesRunOnSqlite(string $kind): void
    {
        $this->assertSame('bob', $this->builder($kind)->where('id', 2)->hold()->first()->owner);
        $this->assertCount(2, $this->builder($kind)->where('balance', '>', 200)->freeze()->get());
        $this->assertSame(4, $this->builder($kind)->hold()->count());
        $this->assertTrue($this->builder($kind)->where('id', 3)->freeze()->exists());
    }

    #[DataProvider('builders')]
    public function testPaginateCountsWithoutTheLock(string $kind): void
    {
        $builder = $this->builder($kind)->hold()->orderBy('id');

        $page = $builder->paginate(2);

        $this->assertSame(4, $page['total']);
        $this->assertSame([1, 2], array_map(fn($row) => (int) (is_array($row) ? $row['id'] : $row->id), $page['data']));

        $calls = $builder->calls->getArrayCopy();

        $this->assertContains(['count', null], $calls);
        $this->assertContains(['get', 'update'], $calls);
        $this->assertNotContains(['count', 'update'], $calls);
    }

    public function testModelForwardsHoldAndFreeze(): void
    {
        $this->assertSame('ann', RowLockAccount::hold()->where('id', 1)->first()->owner);
        $this->assertSame('dee', RowLockAccount::freeze()->where('id', 4)->first()->owner);
    }
}
