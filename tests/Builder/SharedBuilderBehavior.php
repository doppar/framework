<?php

namespace Tests\Unit\Builder;

use Phaseolies\Database\Entity\Builder as EntityBuilder;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Entity\Query\BaseBuilder;
use Phaseolies\Database\Entity\Query\Builder as QueryBuilder;
use Phaseolies\Database\Temporal\TemporalBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\ModelQueryDriverTestCase;

class SharedBuilderItem extends Model
{
    protected $table = 'dpr_shared_items';
    protected $connection = 'default';
    protected $timeStamps = false;
    protected $creatable = ['name', 'grp', 'score'];
}

class SharedBuilderStampedItem extends Model
{
    protected $table = 'dpr_shared_stamped';
    protected $connection = 'default';
    protected $creatable = ['code', 'label'];
}

/**
 * Behaviour that DB::bucket() and the entity builder must share. Every case
 * runs against both builders, so a fix can never reach only one of them.
 */
abstract class SharedBuilderDriverTestCase extends ModelQueryDriverTestCase
{
    protected const ITEMS = 'dpr_shared_items';
    protected const STAMPED = 'dpr_shared_stamped';
    protected const LINKS = 'dpr_shared_links';

    protected function tableDefinitions(): array
    {
        return [
            self::ITEMS => [
                ['name' => 'id', 'type' => 'id'],
                ['name' => 'name', 'type' => 'string', 'unique' => true],
                ['name' => 'grp', 'type' => 'string', 'nullable' => true],
                ['name' => 'score', 'type' => 'integer', 'default' => 0],
            ],
            self::STAMPED => [
                ['name' => 'id', 'type' => 'id'],
                ['name' => 'code', 'type' => 'string', 'unique' => true],
                ['name' => 'label', 'type' => 'string', 'nullable' => true, 'default' => 'none'],
                ['name' => 'created_at', 'type' => 'datetime', 'nullable' => true],
                ['name' => 'updated_at', 'type' => 'datetime', 'nullable' => true],
            ],
            self::LINKS => [
                ['name' => 'code', 'type' => 'string', 'unique' => true],
                ['name' => 'label', 'type' => 'string', 'default' => 'none'],
            ],
        ];
    }

    protected function seedData(): array
    {
        return [
            self::ITEMS => [
                ['name' => 'ann', 'grp' => 'x', 'score' => 10],
                ['name' => 'bob', 'grp' => null, 'score' => 20],
                ['name' => 'cid', 'grp' => 'y', 'score' => 30],
                ['name' => 'dee', 'grp' => null, 'score' => 40],
                ['name' => 'eve', 'grp' => 'x', 'score' => 50],
            ],
            self::STAMPED => [
                ['code' => 'a', 'label' => 'old', 'created_at' => '2020-01-01 00:00:00', 'updated_at' => '2020-01-01 00:00:00'],
            ],
            self::LINKS => [
                ['code' => 'a', 'label' => 'kept'],
            ],
        ];
    }

    public static function builders(): array
    {
        return ['query builder' => ['query'], 'entity builder' => ['entity']];
    }

    private function items(string $builder): QueryBuilder|EntityBuilder
    {
        return $builder === 'query'
            ? new QueryBuilder($this->pdo, self::ITEMS)
            : SharedBuilderItem::query();
    }

    private function names(QueryBuilder|EntityBuilder $query): array
    {
        return array_map(
            fn($row) => is_array($row) ? $row['name'] : $row->name,
            $query->get()->all()
        );
    }

    private function raw(string $sql): array
    {
        return $this->pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
    }

    #[DataProvider('builders')]
    public function testOrWhereWithNullMatchesNullRows(string $builder): void
    {
        $this->assertSame(
            ['ann', 'bob', 'dee'],
            $this->names($this->items($builder)->where('name', 'ann')->orWhere('grp', null)->orderBy('id'))
        );
        $this->assertSame(
            ['ann', 'bob', 'dee'],
            $this->names($this->items($builder)->where('name', 'ann')->orWhere('grp', '=', null)->orderBy('id'))
        );
        $this->assertSame(
            ['ann', 'bob', 'cid', 'eve'],
            $this->names($this->items($builder)->where('name', 'bob')->orWhere('grp', '!=', null)->orderBy('id'))
        );
    }

    #[DataProvider('builders')]
    public function testOrWhereWithNullWorksInsideANestedGroup(string $builder): void
    {
        $query = $this->items($builder)
            ->where('score', '>', 10)
            ->where(fn($nested) => $nested->where('name', 'eve')->orWhere('grp', null))
            ->orderBy('id');

        $this->assertSame(['bob', 'dee', 'eve'], $this->names($query));
    }

    public static function readOnlyCalls(): array
    {
        $calls = [
            'count' => [fn($query) => $query->count(), 5],
            'count of a column' => [fn($query) => $query->count('grp'), 3],
            'exists' => [fn($query) => $query->exists(), true],
            'sum' => [fn($query) => $query->sum('score'), 150.0],
            'avg' => [fn($query) => $query->avg('score'), 30.0],
            'min' => [fn($query) => $query->min('score'), 10.0],
            'max' => [fn($query) => $query->max('score'), 50.0],
            'first' => [fn($query) => $query->first()->name, 'dee'],
            'paginate' => [fn($query) => $query->paginate(2)['total'], 5],
            'cursorPaginate' => [fn($query) => $query->cursorPaginate(2)['has_more'], true],
            'groupConcat' => [fn($query) => strlen($query->groupConcat('name')), 19],
        ];

        $cases = [];

        foreach (self::builders() as $label => [$builder]) {
            foreach ($calls as $name => [$call, $expected]) {
                $cases["{$label}: {$name}"] = [$builder, $call, $expected];
            }
        }

        return $cases;
    }

    #[DataProvider('readOnlyCalls')]
    public function testReadingDoesNotChangeTheQuery(string $builder, \Closure $call, mixed $expected): void
    {
        $query = $this->items($builder)->select('id', 'name', 'score')->orderBy('id', 'DESC')->limit(2)->offset(1);
        $sql = $query->toSql();

        $this->assertSame($expected, $call($query));
        $this->assertSame($sql, $query->toSql());
        $this->assertSame(['dee', 'cid'], $this->names($query));
        $this->assertSame($expected, $call($query));
    }

    #[DataProvider('builders')]
    public function testDistinctDoesNotChangeTheQuery(string $builder): void
    {
        $query = $this->items($builder)->select('name')->orderBy('score');
        $sql = $query->toSql();

        $this->assertCount(5, $query->distinct('score')->all());
        $this->assertSame($sql, $query->toSql());
    }

    /**
     * A method a trait adds to a subclass replaces the inherited one without
     * any warning, so shared behaviour could silently split again.
     */
    public function testTraitsDoNotReplaceSharedMethods(): void
    {
        $base = new \ReflectionClass(BaseBuilder::class);

        foreach ([QueryBuilder::class, EntityBuilder::class, TemporalBuilder::class] as $class) {
            $builder = new \ReflectionClass($class);

            foreach ($base->getMethods() as $method) {
                $used = $builder->getMethod($method->getName());

                if ($used->getDeclaringClass()->getName() !== $base->getName()) {
                    $this->assertSame(
                        $used->getDeclaringClass()->getFileName(),
                        $used->getFileName(),
                        "{$class}::{$method->getName()}() comes from a trait"
                    );
                }
            }
        }
    }

    #[DataProvider('builders')]
    public function testCountingGroupsDoesNotChangeTheQuery(string $builder): void
    {
        $query = $this->items($builder)->select('grp')->whereNotNull('grp')->groupBy('grp')->orderBy('grp');
        $sql = $query->toSql();

        $this->assertSame(2, $query->count());
        $this->assertSame($sql, $query->toSql());
        $this->assertCount(2, $query->get()->all());
    }

    #[DataProvider('builders')]
    public function testCompilingAGroupedQueryDoesNotChangeItsColumns(string $builder): void
    {
        $compiled = $this->items($builder)->groupBy('grp');
        $compiled->toSql();

        $this->assertSame(
            $this->items($builder)->groupBy('grp')->selectRaw('COUNT(*) as total')->toSql(),
            $compiled->selectRaw('COUNT(*) as total')->toSql()
        );
    }

    #[DataProvider('builders')]
    public function testMinAndMaxKeepTextValues(string $builder): void
    {
        $this->assertSame('ann', $this->items($builder)->min('name'));
        $this->assertSame('eve', $this->items($builder)->max('name'));
        $this->assertSame(0.0, $this->items($builder)->where('id', 0)->max('score'));
    }

    #[DataProvider('builders')]
    public function testGroupConcatReturnsTheJoinedText(string $builder): void
    {
        $joined = $this->items($builder)->where('grp', 'x')->groupConcat('name', '|');

        $this->assertEqualsCanonicalizing(['ann', 'eve'], explode('|', $joined));
        $this->assertSame('', $this->items($builder)->where('id', 0)->groupConcat('name'));
    }

    #[DataProvider('builders')]
    public function testInsertReturnsTheNewId(string $builder): void
    {
        $id = $this->items($builder)->insert(['name' => 'fay', 'score' => 1]);

        $this->assertSame(6, $id);
        $this->assertSame('fay', $this->items($builder)->where('id', $id)->first()->name);
    }

    public function testInsertIntoATableWithoutAnIdKeepsTheRowAndTheTransaction(): void
    {
        $pdo = $this->createDriverPdo();
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->beginTransaction();

        $this->assertIsNotString((new QueryBuilder($pdo, self::LINKS))->insert(['code' => 'b']));
        (new QueryBuilder($pdo, self::LINKS))->insert(['code' => 'c']);

        $pdo->commit();

        $this->assertCount(3, $this->raw('SELECT code FROM ' . self::LINKS));
    }

    #[DataProvider('builders')]
    public function testUpsertInsertsAndUpdates(string $builder): void
    {
        $this->items($builder)->upsert([
            ['name' => 'ann', 'score' => 11],
            ['name' => 'fay', 'score' => 60],
        ], 'name');

        $this->assertSame(6, $this->items($builder)->count());
        $this->assertEquals(11, $this->items($builder)->where('name', 'ann')->first()->score);
        $this->assertEquals('x', $this->items($builder)->where('name', 'ann')->first()->grp);
    }

    #[DataProvider('builders')]
    public function testUpsertWithOnlyUniqueColumnsLeavesExistingRowsAlone(string $builder): void
    {
        $this->items($builder)->upsert([['name' => 'ann'], ['name' => 'fay']], 'name');

        $this->assertSame(6, $this->items($builder)->count());
        $this->assertEquals(10, $this->items($builder)->where('name', 'ann')->first()->score);
        $this->assertSame('x', $this->items($builder)->where('name', 'ann')->first()->grp);
    }

    #[DataProvider('builders')]
    public function testUpsertRejectsEmptyAndUnevenRecords(string $builder): void
    {
        foreach ([[[]], [['name' => 'a', 'score' => 1], ['name' => 'b']], [['name' => 'a'], ['name' => 'b', 'grp' => 'x']]] as $records) {
            try {
                $this->items($builder)->upsert($records, 'name');
                $this->fail('upsert() accepted invalid records');
            } catch (\InvalidArgumentException) {
                $this->assertSame(5, $this->items($builder)->count());
            }
        }
    }

    public function testModelUpsertKeepsCreatedAtOfExistingRows(): void
    {
        SharedBuilderStampedItem::query()->upsert([
            ['code' => 'a', 'label' => 'new'],
            ['code' => 'b', 'label' => 'new'],
        ], 'code');

        [$old, $new] = $this->raw('SELECT * FROM ' . self::STAMPED . ' ORDER BY code');

        $this->assertSame('new', $old['label']);
        $this->assertStringStartsWith('2020-01-01', $old['created_at']);
        $this->assertStringStartsNotWith('2020-01-01', $old['updated_at']);
        $this->assertNotNull($new['created_at']);
        $this->assertNotNull($new['updated_at']);
    }

    public function testModelUpsertWritesCreatedAtWhenAskedTo(): void
    {
        SharedBuilderStampedItem::query()->upsert(
            [['code' => 'a', 'label' => 'new', 'created_at' => '2021-02-02 00:00:00']],
            'code'
        );

        $this->assertStringStartsWith('2021-02-02', $this->raw('SELECT * FROM ' . self::STAMPED)[0]['created_at']);
    }

    #[DataProvider('builders')]
    public function testUpdateAndDeleteOnlyTouchMatchingRows(string $builder): void
    {
        $this->assertTrue($this->items($builder)->where('grp', 'x')->update(['score' => 99]));
        $this->assertSame(2, $this->items($builder)->where('score', 99)->count());

        $this->assertTrue($this->items($builder)->where('score', 99)->delete());
        $this->assertSame(['bob', 'cid', 'dee'], $this->names($this->items($builder)->orderBy('id')));
    }

    #[DataProvider('builders')]
    public function testResetClearsTheQuery(string $builder): void
    {
        $query = $this->items($builder)->select('name')->where('id', 1)->orderBy('id')->groupBy('name')
            ->join(self::LINKS, 'name', '=', 'code')->limit(1)->offset(1)->hold();

        $this->assertSame($this->items($builder)->toSql(), $query->reset()->toSql());
    }

    public function testBothBuildersCompileTheSameSql(): void
    {
        $chains = [
            fn($q) => $q->select('id', 'name')->where('score', '>', 5)->orWhere('grp', '!=', 'x'),
            fn($q) => $q->where(fn($n) => $n->where('id', 1)->orWhere(fn($m) => $m->whereNull('grp')->where('id', 2))),
            fn($q) => $q->whereIn('id', [1, 2])->orWhereIn('id', [])->whereNotIn('id', [3])->orWhereNotIn('id', [4]),
            fn($q) => $q->whereBetween('id', [1, 2])->orWhereBetween('id', [3, 4])->whereNotBetween('id', [5, 6])->orWhereNotBetween('id', [7, 8]),
            fn($q) => $q->whereNull('grp')->orWhereNull('name')->whereNotNull('id')->orWhereNotNull('score'),
            fn($q) => $q->whereRaw('score > ?', [1])->groupByRaw('grp')->orderByRaw('grp')->selectRaw('COUNT(*) as total'),
            fn($q) => $q->join(self::LINKS, 'name', '=', 'code', 'left')->groupBy('grp')->newest('id')->oldest('name'),
            fn($q) => $q->omit('grp')->whereName('ann')->whereScore('>', 1)->whereGrp(null)->limit(3)->offset(2),
            fn($q) => $q->whereLike('name', 'a')->orWhereLike('name', 'B', true)->hold(),
            fn($q) => $q->if('', fn($n) => $n->where('id', 1), fn($n) => $n->where('id', 2))->freeze(),
        ];

        foreach ($chains as $index => $chain) {
            $this->assertSame(
                $chain($this->items('entity'))->toSql(),
                $chain($this->items('query'))->toSql(),
                "chain {$index}"
            );
        }
    }
}
