<?php

namespace Tests\Unit\Model\ReservedWords;

use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Attributes\SoftDeletes;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Entity\Query\Builder as QueryBuilder;
use Phaseolies\Database\Entity\Relations\BindTo;
use Phaseolies\Database\Entity\Relations\BindToMany;
use Phaseolies\Database\Entity\Relations\LinkMany;
use Phaseolies\Database\Migration\Blueprint;
use Phaseolies\Database\Migration\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\ModelQueryDriverTestCase;

/**
 * Tables and columns named after SQL keywords are created by the schema
 * builder and used through the query builder and the models.
 */
abstract class ReservedWordsTest extends ModelQueryDriverTestCase
{
    private const TABLES = ['join', 'order', 'group'];

    private Schema $schema;

    protected function tableDefinitions(): array
    {
        return [];
    }

    protected function seedData(): array
    {
        return [];
    }

    protected function setupDatabaseConnections(): void
    {
        parent::setupDatabaseConnections();

        $this->schema = new Schema('default');
        $this->dropTables();

        $this->schema->create('group', function (Blueprint $table) {
            $table->id();
            $table->string('select')->unique();
        });

        $this->schema->create('order', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('group')->unsigned()->nullable();
            $table->string('from', 50);
            $table->string('to', 50)->nullable()->default('nowhere');
            $table->enum('check', ['yes', 'no'])->default('no');
            $table->integer('limit')->default(0)->index();
            $table->dateTime('desc')->nullable();
            $table->json('table')->nullable();
            $table->dateTime('when')->nullable();
            $table->unique(['from', 'to']);
            $table->foreign('group')->references('id')->on('group');
        });

        $this->schema->create('join', function (Blueprint $table) {
            $table->bigInteger('order')->unsigned();
            $table->bigInteger('group')->unsigned();
            $table->string('using')->nullable();
            $table->primary(['order', 'group']);
        });

        (new QueryBuilder($this->pdo, 'group'))->insertMany([['select' => 'red'], ['select' => 'blue']]);
        (new QueryBuilder($this->pdo, 'order'))->insertMany([
            ['group' => 1, 'from' => 'ann', 'to' => 'ben', 'limit' => 10, 'desc' => '2024-03-05 10:20:30', 'table' => '{"a":"x"}'],
            ['group' => 1, 'from' => 'bob', 'to' => 'cat', 'limit' => 20, 'desc' => '2025-04-06 11:21:31', 'table' => '{"a":"y"}'],
            ['group' => 2, 'from' => 'cid', 'to' => 'dan', 'limit' => 30, 'desc' => null, 'table' => null],
        ]);
    }

    protected function tearDownDatabaseConnections(): void
    {
        if (isset($this->schema)) {
            $this->dropTables();
        }

        parent::tearDownDatabaseConnections();
    }

    private function dropTables(): void
    {
        foreach (self::TABLES as $table) {
            $this->schema->dropIfExists($table);
        }
    }

    /**
     * @return array<string, array{0: callable}>
     */
    public static function builders(): array
    {
        return [
            'query builder' => [fn(self $test) => new QueryBuilder($test->pdo, 'order')],
            'model builder' => [fn() => Order::query()],
        ];
    }

    /**
     * @param iterable $rows
     * @return array<int, string>
     */
    private function from(iterable $rows): array
    {
        $names = [];

        foreach ($rows as $row) {
            $names[] = $row['from'];
        }

        sort($names);

        return $names;
    }

    public function testSchemaSeesTheTablesAndColumns(): void
    {
        $this->assertTrue($this->schema->hasTable('order'));
        $this->assertTrue($this->schema->hasColumns('order', ['from', 'to', 'check', 'limit', 'desc']));
        $this->assertTrue($this->schema->hasIndex('order', ['limit']));
    }

    public function testColumnsAreAddedAndDropped(): void
    {
        $this->schema->table('order', function (Blueprint $table) {
            $table->string('where')->nullable()->after('from');
            $table->integer('and')->default(5)->index();
        });

        $this->assertTrue($this->schema->hasColumns('order', ['where', 'and']));

        $this->schema->table('order', fn(Blueprint $table) => $table->dropIndex(['and']));
        $this->schema->dropColumns('order', ['where', 'and']);

        $this->assertFalse($this->schema->hasColumn('order', 'where'));
        $this->assertFalse($this->schema->hasColumn('order', 'and'));
    }

    public function testColumnIsRenamed(): void
    {
        if (
            static::driverName() === 'mysql'
            && version_compare($this->pdo->getAttribute(\PDO::ATTR_SERVER_VERSION), '8.0', '<')
        ) {
            $this->markTestSkipped('RENAME COLUMN needs MySQL 8.0.');
        }

        $this->schema->renameColumn('order', 'to', 'values');

        $this->assertTrue($this->schema->hasColumn('order', 'values'));
        $this->assertFalse($this->schema->hasColumn('order', 'to'));
    }

    public function testDatabaseLevelTableOperations(): void
    {
        $db = new Database('default');

        $this->assertTrue($db->tableExists('order'));
        $this->assertContains('from', $db->getTableColumns('order'));

        $this->schema->drop('join');

        $this->assertFalse($db->tableExists('join'));
    }

    public function testLookingForAMissingTableKeepsTheTransaction(): void
    {
        $db = new Database('default');
        $this->pdo->beginTransaction();

        try {
            $this->assertFalse($db->tableExists('missing'));
            $this->assertFalse($this->schema->hasTable('nowhere.missing'));
            $this->assertTrue($db->tableExists('order'));
            $this->assertSame(1, (int) $this->pdo->query('SELECT 1')->fetchColumn());
        } finally {
            $this->pdo->rollBack();
        }
    }

    #[DataProvider('builders')]
    public function testConditions(callable $make): void
    {
        $query = fn() => $make($this);

        $this->assertSame(['ann'], $this->from($query()->where('from', 'ann')->get()));
        $this->assertSame(['ann', 'cid'], $this->from($query()->where('from', 'ann')->orWhere('to', 'dan')->get()));
        $this->assertSame(['bob'], $this->from($query()->where('order.from', 'bob')->get()));
        $this->assertSame(['ann', 'bob'], $this->from($query()->whereIn('from', ['ann', 'bob'])->get()));
        $this->assertSame(['cid'], $this->from($query()->whereNotIn('order.from', ['ann', 'bob'])->get()));
        $this->assertSame(['bob', 'cid'], $this->from($query()->whereBetween('limit', [15, 35])->get()));
        $this->assertSame(['cid'], $this->from($query()->whereNull('desc')->get()));
        $this->assertSame(['ann', 'bob'], $this->from($query()->whereNotNull('desc')->get()));
        $this->assertSame(['bob'], $this->from($query()->whereLike('from', 'bo')->get()));
        $this->assertSame(
            ['ann', 'cid'],
            $this->from($query()->where(fn($q) => $q->where('from', 'ann')->orWhere('limit', 30))->get())
        );
    }

    #[DataProvider('builders')]
    public function testSelectOrderGroupAndJoin(callable $make): void
    {
        $query = fn() => $make($this);

        $first = $query()->select('from', 'to as using', 'order.limit')->orderBy('from', 'DESC')->first();

        $this->assertSame('cid', $first['from']);
        $this->assertSame('dan', $first['using']);
        $this->assertEquals(30, $first['limit']);

        $groups = $query()->select('group', 'COUNT(*) as total')->groupBy('group')->orderBy('group')->get();

        $this->assertEquals([2, 1], array_map(fn($row) => $row['total'], $groups->all()));

        $largest = $query()->select('group', 'limit')->groupBy('group')->orderBy('group')->get();

        $this->assertEquals([20, 30], array_map(fn($row) => $row['limit'], $largest->all()));

        $joined = $query()
            ->select('order.from', 'group.select as as')
            ->join('group', 'group.id', '=', 'order.group')
            ->where('group.select', 'blue')
            ->first();

        $this->assertSame('cid', $joined['from']);
        $this->assertSame('blue', $joined['as']);
    }

    #[DataProvider('builders')]
    public function testAggregates(callable $make): void
    {
        $query = fn() => $make($this);

        $this->assertSame(3, $query()->count());
        $this->assertSame(2, $query()->count('desc'));
        $this->assertEquals(60, $query()->sum('limit'));
        $this->assertEquals(20, $query()->avg('limit'));
        $this->assertEquals(10, $query()->min('limit'));
        $this->assertEquals(30, $query()->max('limit'));
        $this->assertGreaterThan(0, $query()->variance('limit'));
        $this->assertGreaterThan(0, $query()->stdDev('limit'));
        $this->assertCount(3, $query()->distinct('from')->all());
        $this->assertStringContainsString('ann', $query()->groupConcat('from'));
    }

    #[DataProvider('builders')]
    public function testWrites(callable $make): void
    {
        $query = fn() => $make($this);

        $this->assertNotFalse($query()->insert(['from' => 'eve', 'to' => 'fay', 'limit' => 1]));
        $this->assertTrue($query()->where('from', 'eve')->update(['to' => 'gus', 'limit' => 2]));
        $this->assertSame(1, $query()->where('from', 'eve')->increment('limit', 3, ['check' => 'yes']));
        $this->assertSame(1, $query()->where('from', 'eve')->decrement('limit'));

        $row = $query()->where('from', 'eve')->first();

        $this->assertSame(['gus', 4, 'yes'], [$row['to'], (int) $row['limit'], $row['check']]);

        $query()->upsert([['from' => 'eve', 'to' => 'gus', 'limit' => 9]], ['from', 'to'], ['limit']);

        $this->assertEquals(9, $query()->where('from', 'eve')->first()['limit']);

        $query()->where('from', 'eve')->delete();

        $this->assertSame(3, $query()->count());
    }

    public function testDateAndJsonConditions(): void
    {
        $this->assertSame(['ann'], $this->from(Order::query()->whereDate('desc', '=', '2024-03-05')->get()));
        $this->assertSame(['bob'], $this->from(Order::query()->whereMonth('desc', '=', '4')->get()));
        $this->assertSame(['bob'], $this->from(Order::query()->whereYear('desc', '=', '2025')->get()));
        $this->assertSame(['ann'], $this->from(Order::query()->whereDay('desc', '=', '5')->get()));
        $this->assertSame(['ann'], $this->from(Order::query()->whereTime('desc', '=', '10:20:30')->get()));
        $this->assertSame(
            ['ann'],
            $this->from(Order::query()->whereDateBetween('desc', '2024-01-01', '2024-12-31')->get())
        );
        $this->assertSame(['bob'], $this->from(Order::query()->whereJson('table', '$.a', 'y')->get()));
        $this->assertSame(['ann'], $this->from(Order::query()->iLike('from', 'AN%')->get()));
        $this->assertSame(['cid'], $this->from(Order::query()->wherePattern('from', 'ci%')->get()));
    }

    public function testModelLifecycle(): void
    {
        $order = Order::create(['from' => 'eve', 'to' => 'fay', 'limit' => 5]);
        $order->to = 'gus';
        $order->save();

        $this->assertSame('gus', Order::find($order->id)->to);
        $this->assertSame('eve', Order::updateOrCreate(['from' => 'eve'], ['limit' => 6])->from);

        $order->delete();

        $this->assertNull(Order::query()->where('from', 'eve')->first());
        $this->assertSame(2, Order::query()->purge([1, 2]));
        $this->assertSame(1, Order::query()->count());
    }

    public function testSoftDeleteColumn(): void
    {
        SoftOrder::find(1)->delete();

        $this->assertSame(['bob', 'cid'], $this->from(SoftOrder::query()->get()));
        $this->assertSame(1, SoftOrder::query()->purge([2]));
        $this->assertSame(['cid'], $this->from(SoftOrder::query()->get()));
        $this->assertSame(3, Order::query()->count());
    }

    public function testSubqueries(): void
    {
        $orders = fn() => Order::query()->whereColumn('order.group', 'group.id')->where('from', 'cid');

        $this->assertCount(1, Group::query()->whereExists($orders())->get()->all());
        $this->assertCount(1, Group::query()->whereNotExists($orders())->get()->all());
        $this->assertCount(1, Group::query()->whereIn('id', Order::query()->select('group')->where('from', 'cid'))->get()->all());
        $this->assertTrue(Order::query()->whereIn('from', Order::query()->select('from')->where('from', 'cid'))->update(['to' => 'zed']));
        $this->assertSame(['cid'], $this->from(Order::query()->where('to', 'zed')->get()));
    }

    public function testRelations(): void
    {
        $this->assertSame('red', Order::find(1)->owner->select);
        $this->assertSame(['ann', 'bob'], $this->from(Group::find(1)->orders));
        $this->assertSame(['ann', 'bob'], $this->from(Group::query()->embed('orders')->orderBy('id')->first()->orders));
        $this->assertEquals(2, Group::query()->embedCount('orders')->orderBy('id')->first()->orders_count);
        $this->assertSame('bob', Group::query()->embedMax('orders', 'from')->orderBy('id')->first()->orders_max_from);
        $this->assertSame('ann', Group::query()->embedMin('orders', 'order.from')->orderBy('id')->first()->orders_min_from);
        $this->assertCount(
            1,
            Group::query()->present('orders', fn(Builder $query) => $query->where('from', 'cid'))->get()->all()
        );
        $this->assertCount(1, Group::query()->whereLinked('orders', 'from', 'cid')->get()->all());
    }

    public function testPivotTable(): void
    {
        $order = Order::find(1);

        $this->assertSame(1, $order->groups()->link(1, ['using' => 'a']));

        $order->groups()->relate([1 => ['using' => 'b'], 2 => ['using' => 'c']]);

        $groups = Order::query()->embed('groups')->where('id', 1)->first()->groups->all();
        $pivots = array_map(fn($group) => $group->pivot->using, $groups);
        sort($pivots);

        $this->assertSame(['b', 'c'], $pivots);
        $this->assertCount(2, Order::find(1)->groups->all());
        $this->assertSame(1, $order->groups()->unlink(1));
        $this->assertSame(1, $order->groups()->count());
    }
}

class Order extends Model
{
    protected $table = 'order';
    protected $connection = 'default';
    protected $timeStamps = false;
    protected $creatable = ['group', 'from', 'to', 'check', 'limit', 'desc'];

    public function owner(): BindTo
    {
        return $this->bindTo(Group::class, 'id', 'group');
    }

    public function groups(): BindToMany
    {
        return $this->bindToMany(Group::class, 'order', 'group', 'join');
    }
}

#[SoftDeletes(column: 'when')]
class SoftOrder extends Order
{
}

class Group extends Model
{
    protected $table = 'group';
    protected $connection = 'default';
    protected $timeStamps = false;
    protected $creatable = ['select'];

    public function orders(): LinkMany
    {
        return $this->linkMany(Order::class, 'group', 'id');
    }
}
