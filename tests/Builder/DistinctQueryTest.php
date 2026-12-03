<?php

namespace Tests\Unit\Builder;

use PDO;
use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Attributes\SoftDeletes;
use Phaseolies\Database\Entity\Builder as ModelBuilder;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Entity\Query\Builder as QueryBuilder;
use Phaseolies\DI\Container;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\MockContainer;

class DistinctQueryUser extends Model
{
    protected $table = 'users';
    protected $connection = 'default';
    protected $timeStamps = false;

    public function posts()
    {
        return $this->linkMany(DistinctQueryPost::class, 'user_id', 'id');
    }
}

class DistinctQueryPost extends Model
{
    protected $table = 'posts';
    protected $connection = 'default';
    protected $timeStamps = false;
}

#[SoftDeletes]
class DistinctQueryArchivedUser extends Model
{
    protected $table = 'users';
    protected $connection = 'default';
    protected $timeStamps = false;
}

/**
 * distinct() runs the query as built, through toSql(), selecting only the
 * distinct values of the column.
 *
 * It used to build its own SQL, so it broke on raw ORDER BY entries, dropped
 * joins, limit and offset, and bound groupByRaw() values into SQL that had
 * no GROUP BY.
 */
class DistinctQueryTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, status TEXT, deleted_at TEXT NULL)');
        $this->pdo->exec('CREATE TABLE posts (id INTEGER PRIMARY KEY, user_id INTEGER, status TEXT, published INTEGER)');

        $this->pdo->exec("INSERT INTO users (id, status, deleted_at) VALUES
            (1, 'active', NULL),
            (2, 'banned', NULL),
            (3, 'pending', NULL),
            (4, 'active', NULL),
            (5, 'archived', '2026-01-01 00:00:00')");

        $this->pdo->exec("INSERT INTO posts (id, user_id, status, published) VALUES
            (1, 1, 'draft', 1),
            (2, 2, 'draft', 0),
            (3, 3, 'live', 1),
            (4, 1, 'live', 1)");

        foreach (['connections' => ['default' => $this->pdo], 'transactions' => []] as $property => $value) {
            (new \ReflectionProperty(Database::class, $property))->setValue(null, $value);
        }

        Container::setInstance(new MockContainer());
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

    private function builder(string $kind): QueryBuilder|ModelBuilder
    {
        return $kind === 'query'
            ? new QueryBuilder($this->pdo, 'users')
            : DistinctQueryUser::query();
    }

    #[DataProvider('builders')]
    public function testOrderByRaw(string $kind): void
    {
        $values = $this->builder($kind)
            ->where('id', '<', 5)
            ->orderByRaw('status DESC')
            ->distinct('status');

        $this->assertSame(['pending', 'banned', 'active'], $values->all());
    }

    #[DataProvider('builders')]
    public function testOrderByRawWithBindings(string $kind): void
    {
        $values = $this->builder($kind)
            ->where('id', '<', 5)
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END, status', ['pending'])
            ->distinct('status');

        $this->assertSame(['pending', 'active', 'banned'], $values->all());
    }

    #[DataProvider('builders')]
    public function testMixedOrderByEntries(string $kind): void
    {
        $values = $this->builder($kind)
            ->where('id', '<', 5)
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', ['banned'])
            ->orderBy('status', 'DESC')
            ->distinct('status');

        $this->assertSame(['banned', 'pending', 'active'], $values->all());
    }

    #[DataProvider('builders')]
    public function testJoinIsKeptAndColumnIsQualified(string $kind): void
    {
        $values = $this->builder($kind)
            ->join('posts', 'posts.user_id', '=', 'users.id')
            ->where('posts.published', 1)
            ->orderBy('users.status')
            ->distinct('status');

        $this->assertSame(['active', 'pending'], $values->all());
    }

    #[DataProvider('builders')]
    public function testLimitAndOffset(string $kind): void
    {
        $values = $this->builder($kind)
            ->where('id', '<', 5)
            ->orderBy('status')
            ->limit(2)
            ->offset(1)
            ->distinct('status');

        $this->assertSame(['banned', 'pending'], $values->all());
    }

    #[DataProvider('builders')]
    public function testGroupByRawIsLeftOut(string $kind): void
    {
        $values = $this->builder($kind)
            ->where('id', '<', 5)
            ->groupByRaw('status || ?', ['-x'])
            ->orderBy('status')
            ->distinct('status');

        $this->assertSame(['active', 'banned', 'pending'], $values->all());
    }

    #[DataProvider('builders')]
    public function testBuilderIsNotModified(string $kind): void
    {
        $builder = $this->builder($kind)->where('id', '<', 3)->groupByRaw('status || ?', ['-x']);

        $before = $builder->toSql();

        $builder->distinct('status');

        $this->assertSame($before, $builder->toSql());
        $this->assertStringContainsString('GROUP BY status || ?', $builder->toSql());
    }

    #[DataProvider('builders')]
    public function testUnknownColumnIsRejected(string $kind): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->builder($kind)->distinct('nope');
    }

    public function testSoftDeletedRowsAreSkipped(): void
    {
        $values = DistinctQueryArchivedUser::query()->orderBy('status')->distinct('status');

        $this->assertSame(['active', 'banned', 'pending'], $values->all());
        $this->assertSame(
            ['active', 'archived', 'banned', 'pending'],
            DistinctQueryArchivedUser::query()->withTrashed()->orderBy('status')->distinct('status')->all()
        );
    }

    public function testRelationQueryKeepsItsScope(): void
    {
        $user = DistinctQueryUser::query()->where('id', 1)->first();

        $this->assertSame(['draft', 'live'], $user->posts()->orderBy('status')->distinct('status')->all());
    }
}
