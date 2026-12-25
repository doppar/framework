<?php

namespace Tests\Unit\Builder;

use Phaseolies\Database\Entity\Builder as EntityBuilder;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Entity\Query\BaseBuilder;
use Phaseolies\Database\Entity\Query\Builder as QueryBuilder;
use Phaseolies\Database\Entity\Query\JoinClause;
use Phaseolies\Database\Temporal\TemporalBuilder;
use Phaseolies\DI\Container;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Support\RequestAbortion;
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

enum SharedBuilderGroup: string
{
    case X = 'x';
}

class SharedBuilderAbortion extends RequestAbortion
{
    public function abort(int $code, string $message = '', array $headers = []): void
    {
        throw HttpException::fromStatusCode($code, $message, null, $headers);
    }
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

    private function scores(): array
    {
        return array_map('intval', array_column(
            $this->raw('SELECT name, score FROM ' . self::ITEMS . ' ORDER BY id'),
            'score',
            'name'
        ));
    }

    #[DataProvider('builders')]
    public function testEveryNullComparisonFindsNullRows(string $builder): void
    {
        foreach (['=', 'is', 'IS'] as $operator) {
            $this->assertSame(['bob', 'dee'], $this->names($this->items($builder)->where('grp', $operator, null)->orderBy('id')));
        }

        foreach (['!=', '<>', 'is not', 'IS  NOT'] as $operator) {
            $this->assertSame(['ann', 'cid', 'eve'], $this->names($this->items($builder)->where('grp', $operator, null)->orderBy('id')));
        }

        $this->assertSame(
            ['ann', 'bob', 'cid', 'eve'],
            $this->names($this->items($builder)->where('name', 'bob')->orWhere('grp', '<>', null)->orderBy('id'))
        );
    }

    #[DataProvider('builders')]
    public function testOffsetWorksWithoutALimit(string $builder): void
    {
        $this->assertSame(['dee', 'eve'], $this->names($this->items($builder)->orderBy('id')->offset(3)));
    }

    #[DataProvider('builders')]
    public function testDeleteHonoursOrderLimitAndOffset(string $builder): void
    {
        $this->items($builder)->orderBy('score', 'DESC')->limit(2)->delete();
        $this->assertSame(['ann', 'bob', 'cid'], array_keys($this->scores()));

        $this->items($builder)->orderBy('score')->offset(1)->limit(1)->delete();
        $this->assertSame(['ann', 'cid'], array_keys($this->scores()));

        $this->items($builder)->orderBy('score')->offset(1)->delete();
        $this->assertSame(['ann'], array_keys($this->scores()));
    }

    #[DataProvider('builders')]
    public function testUpdateAndIncrementHonourOrderLimitAndOffset(string $builder): void
    {
        $this->items($builder)->where('score', '>', 10)->orderByRaw('score * ? DESC', [1])->limit(1)->update(['score' => 5]);
        $this->assertSame(['ann' => 10, 'bob' => 20, 'cid' => 30, 'dee' => 40, 'eve' => 5], $this->scores());

        $this->assertSame(1, $this->items($builder)->orderBy('id')->offset(2)->limit(1)->increment('score', 100));
        $this->assertSame(['ann' => 10, 'bob' => 20, 'cid' => 130, 'dee' => 40, 'eve' => 5], $this->scores());
    }

    #[DataProvider('builders')]
    public function testWritesHonourAJoin(string $builder): void
    {
        $this->pdo->exec('INSERT INTO ' . self::LINKS . " (code, label) VALUES ('x', 'yes'), ('y', 'no')");

        $joined = fn() => $this->items($builder)
            ->join(self::LINKS, self::LINKS . '.code', '=', self::ITEMS . '.grp')
            ->where(self::LINKS . '.label', 'yes');

        $joined()->update(['score' => 1]);
        $this->assertSame(['ann' => 1, 'bob' => 20, 'cid' => 30, 'dee' => 40, 'eve' => 1], $this->scores());

        $joined()->delete();
        $this->assertSame(['bob', 'cid', 'dee'], array_keys($this->scores()));
    }

    private function joinable(string $builder): QueryBuilder|EntityBuilder
    {
        $this->pdo->exec('DELETE FROM ' . self::LINKS);
        $this->pdo->exec('INSERT INTO ' . self::LINKS . " (code, label) VALUES ('x', 'yes'), ('y', 'no'), ('z', 'yes')");

        return $this->items($builder)->select('name', 'label')->orderBy('name')->orderBy('label');
    }

    private function pairs(QueryBuilder|EntityBuilder $query): array
    {
        return array_map(fn($row) => ($row['name'] ?? '-') . ':' . ($row['label'] ?? '-'), $query->get()->all());
    }

    #[DataProvider('builders')]
    public function testJoinShortcutsKeepTheRightRows(string $builder): void
    {
        $left = $this->joinable($builder)->leftJoin(self::LINKS, 'code', '=', 'grp');
        $this->assertSame(['ann:yes', 'bob:-', 'cid:no', 'dee:-', 'eve:yes'], $this->pairs($left));
        $this->assertSame($left->toSql(), $this->joinable($builder)->leftJoin(self::LINKS, 'code', 'grp')->toSql());

        $right = $this->joinable($builder)->rightJoin(self::LINKS, 'code', '=', 'grp');
        $this->assertEqualsCanonicalizing(['ann:yes', 'cid:no', 'eve:yes', '-:yes'], $this->pairs($right));

        $cross = $this->joinable($builder)->crossJoin(self::LINKS)->where('name', 'bob');
        $this->assertSame(['bob:no', 'bob:yes', 'bob:yes'], $this->pairs($cross));
        $this->assertSame(15, $this->joinable($builder)->crossJoin(self::LINKS)->count());
        $this->assertCount(3, $this->joinable($builder)->join(self::LINKS, 'code', '=', 'grp', 'cross')->get()->all());
    }

    #[DataProvider('builders')]
    public function testAJoinCanHaveSeveralConditions(string $builder): void
    {
        $both = $this->joinable($builder)
            ->where('score', '<', 50)
            ->leftJoin(self::LINKS, fn(JoinClause $join) => $join->on('code', '=', 'grp')->where('label', 'yes'));

        $this->assertSame(['ann:yes', 'bob:-', 'cid:-', 'dee:-'], $this->pairs($both));
        $this->assertSame(4, $both->count());
        $this->assertSame(100.0, $both->sum('score'));

        $either = $this->joinable($builder)->join(self::LINKS, fn(JoinClause $join) => $join
            ->on(fn(JoinClause $group) => $group->on('code', 'grp')->orWhere('code', 'z'))
            ->whereIn('label', ['yes', 'maybe'])
            ->whereNotIn('name', ['dee'])
            ->whereNotNull('label'));

        $this->assertSame(['ann:yes', 'ann:yes', 'bob:yes', 'cid:yes', 'eve:yes', 'eve:yes'], $this->pairs($either));
        $this->assertSame(['bob:no', 'dee:no'], $this->pairs(
            $this->joinable($builder)->join(self::LINKS, fn(JoinClause $join) => $join->whereNull('grp')->where('label', '!=', 'yes'))
        ));
        $this->assertSame(['ann:yes', 'cid:no', 'eve:yes'], $this->pairs(
            $this->joinable($builder)->join(self::LINKS, fn(JoinClause $join) => $join->on('code', 'grp')->where('label', '<>', null))
        ));
        $this->assertCount(4, $this->joinable($builder)->join(self::LINKS, fn(JoinClause $join) => $join->on('code', 'grp')->orOn('name', '=', 'label')->orWhere('score', '>', 40)->where('code', 'y')->orOn('code', 'grp'))->get()->all());
    }

    #[DataProvider('builders')]
    public function testJoinValuesAreBoundBeforeTheOtherValues(string $builder): void
    {
        $query = fn() => $this->joinable($builder)
            ->where('score', '>', 5)
            ->join(self::LINKS, fn(JoinClause $join) => $join->on('code', 'grp')->where('label', 'yes'))
            ->orderByRaw('CASE WHEN score = ? THEN 0 ELSE 1 END', [50]);

        $this->assertSame(['ann:yes', 'eve:yes'], $this->pairs($query()));
        $this->assertSame(2, $query()->count());

        $grouped = $this->items($builder)->selectRaw('label, COUNT(*) as total')->where('score', '>', 5)
            ->join(self::LINKS, fn(JoinClause $join) => $join->on('code', 'grp')->where('label', 'yes'))
            ->groupBy('label')->having('total', '>', 1);
        $this->assertCount(1, $grouped->get()->all());

        $this->items($builder)
            ->join(self::LINKS, fn(JoinClause $join) => $join->on('code', 'grp')->where('label', 'yes'))
            ->where('score', '>', 20)
            ->update(['score' => 1]);
        $this->assertSame(['ann' => 10, 'bob' => 20, 'cid' => 30, 'dee' => 40, 'eve' => 1], $this->scores());
    }

    #[DataProvider('builders')]
    public function testJoinsRefuseUnsafeInput(string $builder): void
    {
        $joins = [
            fn($q) => $q->leftJoin(self::LINKS . ' ON 1=1 --', 'code', '=', 'grp'),
            fn($q) => $q->crossJoin(self::LINKS . '; DROP TABLE x'),
            fn($q) => $q->rightJoin(self::LINKS, 'code', 'LIKE', 'grp'),
            fn($q) => $q->leftJoin(self::LINKS, 'code'),
            fn($q) => $q->join(self::LINKS, fn($join) => null),
            fn($q) => $q->join(self::LINKS, fn($join) => $join->on(fn($group) => null)),
            fn($q) => $q->join(self::LINKS, fn($join) => $join->on('code', '=', "grp' OR 1=1")),
            fn($q) => $q->join(self::LINKS, fn($join) => $join->where('1=1 OR code', 'x')),
            fn($q) => $q->join(self::LINKS, fn($join) => $join->on(fn($group) => $group->where('code', '= 1 OR', 'x'))),
        ];

        foreach ($joins as $index => $join) {
            try {
                $join($this->items($builder));
                $this->fail("Join {$index} was accepted.");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function statusOf(\Closure $callback): array
    {
        Container::getInstance()->bind('abort', fn() => new SharedBuilderAbortion());

        try {
            $callback();
        } catch (HttpException $e) {
            return [$e->getStatusCode(), $e->getMessage()];
        }

        $this->fail('The request was not aborted.');
    }

    #[DataProvider('builders')]
    public function testFirstOrAbort(string $builder): void
    {
        $this->assertSame('eve', $this->items($builder)->orderBy('id', 'DESC')->firstOrAbort()['name']);
        $this->assertSame(404, $this->statusOf(fn() => $this->items($builder)->where('id', 0)->firstOrAbort())[0]);
        $this->assertSame([410, 'Gone'], $this->statusOf(fn() => $this->items($builder)->where('id', 0)->firstOrAbort(410, 'Gone')));
    }

    public function testFindOrAbort(): void
    {
        $this->assertSame('ann', SharedBuilderItem::findOrAbort(1)->name);
        $this->assertSame('ann', SharedBuilderItem::firstOrAbort()->name);
        $this->assertCount(2, SharedBuilderItem::findOrAbort([1, '2', 2])->all());
        $this->assertCount(2, SharedBuilderItem::select('name')->findOrAbort([1, 2])->all());
        $this->assertCount(0, SharedBuilderItem::findOrAbort([])->all());

        $this->assertSame([403, 'No'], $this->statusOf(fn() => SharedBuilderItem::findOrAbort(99, 403, 'No')));
        $this->assertSame(404, $this->statusOf(fn() => SharedBuilderItem::findOrAbort(null))[0]);
        $this->assertSame(404, $this->statusOf(fn() => SharedBuilderItem::findOrAbort([1, 99]))[0]);
        $this->assertSame(404, $this->statusOf(fn() => SharedBuilderItem::where('name', 'bob')->findOrAbort(1))[0]);
    }

    #[DataProvider('builders')]
    public function testCursorPaginationVisitsEveryRowOnce(string $builder): void
    {
        $queries = [
            'an OR condition' => [fn() => $this->items($builder)->where('grp', 'x')->orWhere('grp', null), 'id', ['ann', 'bob', 'dee', 'eve']],
            'its own order' => [fn() => $this->items($builder)->orderBy('score', 'DESC'), 'id', ['ann', 'bob', 'cid', 'dee', 'eve']],
            'a qualified column' => [fn() => $this->items($builder), self::ITEMS . '.id', ['ann', 'bob', 'cid', 'dee', 'eve']],
            'a selection without the key' => [fn() => $this->items($builder)->select('name'), 'id', ['ann', 'bob', 'cid', 'dee', 'eve']],
        ];

        foreach ($queries as $case => [$query, $column, $expected]) {
            $seen = [];
            $cursor = null;

            for ($page = 0; $page < 5; $page++) {
                $result = $query()->cursorPaginate(2, $column, 'asc', $cursor);

                foreach ($result['data'] as $row) {
                    $seen[] = is_array($row) ? $row['name'] : $row->name;
                }

                if (($cursor = $result['next_cursor']) === null) {
                    break;
                }

                $this->assertMatchesRegularExpression('/^[\w-]+$/', $cursor);
            }

            $this->assertSame($expected, $seen, $case);
        }
    }

    #[DataProvider('builders')]
    public function testCursorsFromBeforeTheyWereUrlSafeStillWork(string $builder): void
    {
        $page = $this->items($builder)->cursorPaginate(2, 'id', 'asc', base64_encode(json_encode(['v' => 3])));

        $this->assertCount(2, $page['data']);
        $this->assertSame(['dee', 'eve'], array_map(fn($row) => is_array($row) ? $row['name'] : $row->name, [...$page['data']]));
    }

    #[DataProvider('builders')]
    public function testDatesAndEnumsAreBound(string $builder): void
    {
        $this->pdo->exec('UPDATE ' . self::STAMPED . " SET created_at = '2025-12-25 10:00:00'");

        $stamped = fn() => $builder === 'query'
            ? new QueryBuilder($this->pdo, self::STAMPED)
            : SharedBuilderStampedItem::query();

        $this->assertSame(['ann', 'eve'], $this->names($this->items($builder)->where('grp', SharedBuilderGroup::X)->orderBy('id')));
        $this->assertSame(['ann', 'eve'], $this->names($this->items($builder)->whereIn('grp', [SharedBuilderGroup::X])->orderBy('id')));
        $this->assertSame(1, $stamped()->where('created_at', '>', new \DateTimeImmutable('2025-12-25 09:59:59'))->count());
        $this->assertSame(1, $stamped()->whereDate('created_at', new \DateTimeImmutable('2025-12-25 23:00:00'))->count());
        $this->assertSame(1, $stamped()->whereMonth('created_at', new \DateTimeImmutable('2020-12-01'))->count());
        $this->assertSame(1, $stamped()->whereTime('created_at', '>=', new \DateTimeImmutable('2020-01-01 10:00:00'))->count());
        $this->assertSame(0, $stamped()->whereDate('created_at', null)->count());
        $this->assertSame(1, $stamped()->whereDate('created_at', '!=', null)->count());
    }

    #[DataProvider('builders')]
    public function testRawConditionsWithTheSameBindingKeysKeepEveryValue(string $builder): void
    {
        $this->assertSame(['bob', 'cid'], $this->names(
            $this->items($builder)->whereRaw('score > ?', ['v' => 10])->whereRaw('score < ?', ['v' => 40])->orderBy('id')
        ));
    }

    #[DataProvider('builders')]
    public function testGroupedQueriesUnderstandAliases(string $builder): void
    {
        $rows = $this->items($builder)->select('grp', 'name as label')->whereNotNull('grp')->groupBy('grp')->orderBy('grp')->get()->all();

        $this->assertCount(2, $rows);
        $this->assertSame('cid', $rows[1]['label']);
        $this->assertSame(2, $this->items($builder)->selectRaw('UPPER(grp) as big')->whereNotNull('grp')->groupBy('big')->count());
    }

    private function groupNames(QueryBuilder|EntityBuilder $query): array
    {
        return array_map(fn($row) => $row['grp'], $query->get()->all());
    }

    #[DataProvider('builders')]
    public function testRowsCanBeGroupedBySeveralColumns(string $builder): void
    {
        $this->pdo->exec('INSERT INTO ' . self::ITEMS . " (name, grp, score) VALUES ('fay', 'x', 10)");
        $query = fn() => $this->items($builder)->selectRaw('grp, score, COUNT(*) as total')->whereNotNull('grp');
        $groups = fn($query) => array_map(
            fn($row) => [$row['grp'], (int) $row['score'], (int) $row['total']],
            $query->orderBy('grp')->orderBy('score')->get()->all()
        );
        $expected = [['x', 10, 2], ['x', 50, 1], ['y', 30, 1]];

        $this->assertSame($expected, $groups($query()->groupBy('grp', 'score')));
        $this->assertSame($expected, $groups($query()->groupBy(['grp', 'score'])));
        $this->assertSame($expected, $groups($query()->groupBy('grp')->groupBy('score')));
        $this->assertSame($expected, $groups($query()->groupBy(self::ITEMS . '.grp', self::ITEMS . '.score')));
        $this->assertSame([['x', 10, 2]], $groups($query()->groupBy('grp', 'score')->having('total', '>', 1)));
        $this->assertSame([['x', 50, 1], ['y', 30, 1]], $groups($query()->groupBy('grp', 'score')->having('score', '>', 10)));
        $this->assertSame(3, $query()->groupBy('grp', 'score')->count());
        $this->assertSame(3, (int) $query()->groupBy('grp', 'score')->orderBy('grp')->paginate(1)['total']);
    }

    #[DataProvider('builders')]
    public function testGroupByRefusesUnsafeOrMissingColumns(string $builder): void
    {
        foreach ([[], [[]], ['grp', 'name; DROP TABLE x'], [['grp', '1=1 --']]] as $columns) {
            $query = $this->items($builder);
            $sql = $query->toSql();

            try {
                $query->groupBy(...$columns);
                $this->fail('groupBy() accepted ' . json_encode($columns));
            } catch (\InvalidArgumentException) {
                $this->assertSame($sql, $query->toSql());
            }
        }
    }

    #[DataProvider('builders')]
    public function testUnionCombinesTheRowsOfQueries(string $builder): void
    {
        $items = fn() => $this->items($builder);
        $low = fn() => $items()->where('score', '<', 30);
        $x = fn() => $items()->where('grp', 'x');

        $this->assertSame(['ann', 'bob', 'eve'], $this->names($low()->union($x())->orderBy('id')));
        $this->assertSame(['ann', 'ann', 'bob', 'eve'], $this->names($low()->unionAll($x())->orderBy('id')));
        $this->assertSame(['ann', 'bob', 'cid', 'eve'], $this->names(
            $low()->union($x())->union($items()->where('name', 'cid'))->orderBy('id')
        ));
        $this->assertSame(['ann', 'bob', 'eve'], $this->names($low()->unionAll($x())->union($x())->orderBy('id')));
        $this->assertSame(['ann', 'ann', 'ann', 'bob', 'eve', 'eve'], $this->names(
            $low()->union($x())->unionAll($x())->unionAll($low()->where('name', 'ann'))->orderBy('id')
        ));
        $this->assertSame(['ann', 'ann', 'eve', 'eve'], $this->names(($query = $x())->unionAll($query)->orderBy('id')));

        $stamped = new QueryBuilder($this->pdo, self::STAMPED);
        $this->assertSame(['ann', 'old'], $this->names(
            $items()->select('name', 'grp')->where('name', 'ann')->union($stamped->select('label', 'code'))->orderBy('name')
        ));
    }

    #[DataProvider('builders')]
    public function testEveryQueryOfAUnionKeepsItsOwnClauses(string $builder): void
    {
        $items = fn() => $this->items($builder);
        $top = fn() => $items()->orderBy('score', 'DESC')->limit(1);

        $this->assertSame(['ann', 'eve'], $this->names($items()->orderBy('score')->limit(1)->union($top())->orderBy('id')));
        $this->assertSame(['bob', 'eve'], $this->names($items()->orderBy('id')->offset(1)->limit(1)->unionAll($top())->orderBy('id')));
        $this->assertSame(['ann', 'eve'], $this->names(
            $items()->union($items())->orderBy('id')->limit(1)->union($top())->orderBy('id')
        ));
        $this->assertSame(['ann', 'cid'], $this->names(
            $items()->where('name', 'cid')->union($items()->where('name', 'ann')->union($items()->where('name', 'cid')))->orderBy('id')
        ));

        $later = $items()->where('name', 'bob');
        $query = $items()->where('name', 'ann')->union($later);
        $copy = (clone $query)->union($items()->where('name', 'cid'));
        $later->where('id', 0);
        $this->assertSame(['ann', 'bob'], $this->names($query->orderBy('id')));
        $this->assertSame(['ann', 'bob', 'cid'], $this->names($copy->orderBy('id')));
    }

    #[DataProvider('builders')]
    public function testClausesAfterAUnionApplyToAllOfItsRows(string $builder): void
    {
        $query = fn() => $this->items($builder)->whereRaw('score < ?', [30])->unionAll($this->items($builder)->where('grp', 'x'));

        $this->assertSame(['bob', 'eve'], $this->names($query()->where('score', '>', 10)->orderBy('id')));
        $this->assertSame(['bob', 'eve'], $this->names($query()->whereIn('name', ['bob', 'eve'])->orderBy(self::ITEMS . '.id')));
        $this->assertSame(['ann', 'bob'], $this->names($query()->orderByRaw('score * ?', [1])->offset(1)->limit(2)));
        $this->assertSame(['eve'], $this->names($query()->select('name')->orderBy('score', 'DESC')->limit(1)));
        $this->assertSame(4, $query()->count());
        $this->assertSame(90.0, $query()->sum('score'));
        $this->assertSame(50.0, $query()->max('score'));
        $this->assertTrue($query()->exists());
        $this->assertFalse($query()->where('score', '>', 50)->exists());
        $this->assertSame('eve', $query()->orderBy('score', 'DESC')->first()['name']);
        $this->assertSame(4, (int) $query()->orderBy('id')->paginate(3)['total']);
        $this->assertCount(3, $query()->orderBy('id')->browse(3)['data']);
        $this->assertSame(['ann', 'bob', 'eve'], $query()->distinct('name')->sort()->values()->all());
        $this->assertSame([['x', 3], [null, 1]], array_map(
            fn($row) => [$row['grp'], (int) $row['total']],
            $query()->selectRaw('grp, COUNT(*) as total')->groupBy('grp')->orderBy('total', 'DESC')->get()->all()
        ));
        $this->assertSame(['x'], $this->groupNames($query()->groupBy('grp')->havingRaw('COUNT(*) > ?', [1])));
        $this->assertSame(['id', 'name', 'score'], array_keys((array) $this->pdo->query(
            $this->items($builder)->union($this->items($builder))->omit('grp')->toSql()
        )->fetch(\PDO::FETCH_ASSOC)));
        $this->assertSame(['ann', 'bob', 'cid', 'eve'], $this->names(
            $this->items($builder)->whereIn('id', $query()->select('id'))->orWhere('name', 'cid')->orderBy('id')
        ));
        $this->assertSame(['ann', 'cid'], $this->names($this->items($builder)->whereIn('id', $this->items($builder)
            ->select('id')->where('name', 'ann')->union($this->items($builder)->select('id')->where('name', 'cid')))->orderBy('id')));
        $this->assertSame(['ann'], $this->names(
            $query()->union($this->items($builder))->join(self::LINKS . ' as l', fn($join) => $join->on('l.code', '!=', 'name')->where('l.label', 'kept'))
                ->select('name')->where('name', 'ann')
        ));
        $this->assertSame(['ann', 'bob', 'cid', 'dee', 'eve'], $this->names($query()->reset()->orderBy('id')));
    }

    #[DataProvider('builders')]
    public function testAUnionCannotBeWrittenOrLocked(string $builder): void
    {
        $calls = [
            fn($query) => $query->update(['score' => 0]),
            fn($query) => $query->delete(),
            fn($query) => $query->increment('score'),
            fn($query) => $query->hold()->get(),
        ];

        foreach ($calls as $index => $call) {
            try {
                $call($this->items($builder)->union($this->items($builder)));
                $this->fail("Call {$index} accepted a union.");
            } catch (\LogicException $e) {
                $this->assertStringContainsString('union', $e->getMessage());
            }
        }

        $this->assertSame(150, array_sum($this->scores()));

        $this->pdo->beginTransaction();
        $locked = $this->items($builder)->where('name', 'ann')->hold()->unionAll($this->items($builder)->where('name', 'bob')->freeze());
        $this->assertSame(['ann', 'bob'], $this->names($locked->orderBy('id')));
        $this->pdo->rollBack();
    }

    #[DataProvider('builders')]
    public function testHavingFiltersGroupsByAlias(string $builder): void
    {
        $query = fn() => $this->items($builder)->selectRaw('grp, COUNT(*) as total, SUM(score) as points')->groupBy('grp')->orderBy('grp');

        $this->assertSame(['y'], $this->groupNames($query()->having('total', 1)));
        $this->assertSame(['x'], $this->groupNames($query()->whereNotNull('grp')->having('total', '>', 1)));
        $this->assertSame(['x'], $this->groupNames($query()->whereNotNull('grp')->having('total', '>=', '2')));
        $this->assertSame(['x', 'y'], $this->groupNames($query()->whereNotNull('grp')->having('total', '>', 1)->having('points', '=', 30, 'OR')));
        $this->assertSame([], $this->groupNames($query()->having('total', '>', 1)->having('points', '<', 60)));
        $this->assertSame(['x', 'y'], $this->groupNames($query()->having('grp', '!=', null)));
        $this->assertSame([null], $this->groupNames($query()->having('grp', null)));
        $this->assertSame(['x'], $this->groupNames($query()->having('grp', SharedBuilderGroup::X)));
    }

    #[DataProvider('builders')]
    public function testRawConditionsCanBeAlternatives(string $builder): void
    {
        $names = fn($query) => $this->names($query->orderBy('id'));

        $this->assertSame(['ann', 'eve'], $names($this->items($builder)->where('name', 'ann')->orWhereRaw('score > ?', [40])));
        $this->assertSame(['ann', 'bob', 'eve'], $names(
            $this->items($builder)->whereRaw('score = ?', [10])->orWhereRaw('score = ?', [20])->orWhereRaw('score = 50')
        ));
        $this->assertSame(['eve'], $names($this->items($builder)->orWhereRaw('score > ?', [40])));
        $this->assertSame(['bob'], $names($this->items($builder)->where('score', '<', 30)->where(
            fn($query) => $query->where('name', 'bob')->orWhereRaw('score > ?', [40])
        )));
    }

    #[DataProvider('builders')]
    public function testHavingConditionsCanBeAlternatives(string $builder): void
    {
        $query = fn() => $this->items($builder)->selectRaw('grp, COUNT(*) as total, SUM(score) as points')
            ->whereNotNull('grp')->groupBy('grp')->orderBy('grp');

        $this->assertSame(['x', 'y'], $this->groupNames($query()->having('total', '>', 1)->orHaving('points', 30)));
        $this->assertSame(['x'], $this->groupNames($query()->having('total', '>', 1)->orHaving('points', '>', 1000)));
        $this->assertSame(['x', 'y'], $this->groupNames($query()->having('total', '>', 100)->orHaving('grp', '!=', null)));
        $this->assertSame([], $this->groupNames($query()->having('total', '>', 100)->orHaving('grp', null)));
        $this->assertSame(['x', 'y'], $this->groupNames($query()->havingRaw('COUNT(*) > ?', [1])->orHavingRaw('SUM(score) = ?', [30])));
        $this->assertSame(['y'], $this->groupNames($query()->orHavingRaw('SUM(score) = ?', [30])));
        $this->assertSame(2, $query()->having('total', '>', 1)->orHavingRaw('SUM(score) = ?', [30])->count());
    }

    #[DataProvider('builders')]
    public function testHavingComparesFractions(string $builder): void
    {
        $query = fn() => $this->items($builder)->selectRaw('grp, AVG(score) as average')->whereNotNull('grp')->groupBy('grp')->orderBy('grp');

        $this->assertSame(['x', 'y'], $this->groupNames($query()->having('average', '>', 29.5)));
        $this->assertSame([], $this->groupNames($query()->having('average', '>', 30.5)));
        $this->assertSame([], $this->groupNames($query()->having('average', '>', '30.5')));
        $this->assertSame(['x', 'y'], $this->groupNames($query()->havingRaw('AVG(score) > ?', [29.5])));
        $this->assertSame([], $this->groupNames($query()->havingRaw("AVG(score) > ? AND '?' = '?'", [30.5])));
    }

    #[DataProvider('builders')]
    public function testHavingUsesTheValueAGroupShows(string $builder): void
    {
        $this->assertSame(['x'], $this->groupNames($this->items($builder)->select('grp', 'score')->whereNotNull('grp')->groupBy('grp')->having('score', '>', 30)));
        $this->assertSame(['x'], $this->groupNames($this->items($builder)->select('grp')->whereNotNull('grp')->groupBy('grp')->having('score', '>', 30)));
        $this->assertSame(['x'], $this->groupNames($this->items($builder)->select('grp', 'name as label')->whereNotNull('grp')->groupBy('grp')->having('label', 'eve')));
        $this->assertSame(['x'], $this->groupNames($this->items($builder)->selectRaw('grp, SUM(score) as score')->whereNotNull('grp')->groupBy('grp')->having('score', 60)));

        $rows = $this->items($builder)->selectRaw("COALESCE(grp, 'a,b') as label, COUNT(*) as total")->groupBy('label')->having('label', 'a,b')->get()->all();
        $this->assertCount(1, $rows);
        $this->assertSame(2, (int) $rows[0]['total']);
    }

    #[DataProvider('builders')]
    public function testHavingBindingsKeepTheirPlace(string $builder): void
    {
        $query = $this->items($builder)
            ->selectRaw('COUNT(*) as total, MAX(grp) as grp')
            ->where('score', '>', 5)
            ->groupByRaw("COALESCE(grp, 'none')")
            ->havingRaw('COUNT(*) > ?', [1])
            ->having('total', '<', 9)
            ->orderByRaw('CASE WHEN MAX(grp) = ? THEN 0 ELSE 1 END', ['x']);

        $this->assertSame(['x', null], $this->groupNames($query));
        $this->assertSame(2, $query->count());
    }

    #[DataProvider('builders')]
    public function testCountsAndAggregatesHonourHaving(string $builder): void
    {
        $query = $this->items($builder)->selectRaw('grp, COUNT(*) as total')->whereNotNull('grp')->groupBy('grp')->having('total', '>', 1);
        $sql = $query->toSql();

        $this->assertSame(1, $query->count());
        $this->assertTrue($query->exists());
        $this->assertSame(60.0, $query->sum('score'));
        $this->assertSame('x', $query->first()['grp']);
        $this->assertSame($sql, $query->toSql());
        $this->assertSame(1, $this->items($builder)->select('grp')->whereNotNull('grp')->groupBy('grp')->having('score', '>', 30)->count());

        $whole = fn(int $least) => $this->items($builder)->selectRaw('COUNT(*) as total')->having('total', '>', $least);
        $this->assertSame([1, 0], [$whole(4)->count(), $whole(5)->count()]);
        $this->assertCount(1, $whole(4)->get()->all());
        $this->assertCount(0, $whole(5)->get()->all());
    }

    #[DataProvider('builders')]
    public function testHavingRefusesUnsafeInput(string $builder): void
    {
        foreach ([['COUNT(*)', '>', 1], ['id', '> 1 OR 1 =', 1], ['id', '=', 1, 'OR 1=1 OR']] as $arguments) {
            try {
                $this->items($builder)->groupBy('grp')->having(...$arguments);
                $this->fail('Accepted ' . implode(' ', $arguments));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public static function rowOperations(): array
    {
        $calls = [
            'delete' => fn($q) => $q->delete(),
            'update' => fn($q) => $q->update(['score' => 0]),
            'increment' => fn($q) => $q->increment('score'),
            'distinct' => fn($q) => $q->distinct('name'),
            'cursorPaginate' => fn($q) => $q->cursorPaginate(2),
        ];

        $cases = [];

        foreach ($calls as $name => $call) {
            foreach (['query', 'entity'] as $builder) {
                $cases["{$name} on the {$builder} builder"] = [$builder, $call];
            }
        }

        return $cases;
    }

    #[DataProvider('rowOperations')]
    public function testOperationsOnRowsRefuseHaving(string $builder, \Closure $call): void
    {
        $before = $this->scores();

        try {
            $call($this->items($builder)->groupBy('grp')->havingRaw('COUNT(*) > 1'));
            $this->fail('The having() condition was ignored.');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('having()', $e->getMessage());
        }

        $this->assertSame($before, $this->scores());
    }

    #[DataProvider('builders')]
    public function testStatisticsMeanTheSameOnEveryDatabase(string $builder): void
    {
        $this->assertEqualsWithDelta(200.0, $this->items($builder)->variance('score'), 0.001);
        $this->assertEqualsWithDelta(14.142, $this->items($builder)->stdDev('score'), 0.001);
        $this->assertSame(14, strlen($this->items($builder)->groupConcat('score')));
        $this->assertSame(['ann', 'eve'], $this->names($this->items($builder)->whereLike('score', '1')->orWhereLike('score', '5')->orderBy('id')));
    }

    #[DataProvider('builders')]
    public function testLockedQueriesCanBeAggregated(string $builder): void
    {
        $this->pdo->beginTransaction();

        try {
            $this->assertSame(5, $this->items($builder)->hold()->count());
            $this->assertSame(150.0, $this->items($builder)->hold()->sum('score'));
        } finally {
            $this->pdo->rollBack();
        }
    }

    #[DataProvider('builders')]
    public function testOmitWorksOnAnAliasedTable(string $builder): void
    {
        $query = $builder === 'query'
            ? new QueryBuilder($this->pdo, self::ITEMS . ' as i')
            : SharedBuilderItem::query()->from(self::ITEMS . ' as i');

        $row = $query->omit('score', 'grp')->orderBy('i.id')->get()->all()[0];

        $this->assertSame(['id', 'name'], array_keys(is_array($row) ? $row : $row->getAttributes()));
    }

    #[DataProvider('builders')]
    public function testDistinctAcceptsItsOwnQualifiedColumn(string $builder): void
    {
        $this->assertCount(3, $this->items($builder)->distinct(self::ITEMS . '.grp')->all());
    }

    public function testInsertDoesNotReturnTheIdOfAnotherTable(): void
    {
        $this->assertSame(6, (new QueryBuilder($this->pdo, self::ITEMS))->insert(['name' => 'fay']));

        $id = (new QueryBuilder($this->pdo, self::LINKS))->insert(['code' => 'b']);

        $this->assertSame(static::driverName() === 'sqlite' ? 2 : false, $id);
    }

    public function testIgnoringErrorsStillUpdatesExistingRows(): void
    {
        $links = fn() => new QueryBuilder($this->pdo, self::LINKS);

        $links()->upsert([
            ['code' => 'a', 'label' => 'one'],
            ['code' => 'b', 'label' => 'two'],
            ['code' => 'b', 'label' => 'three'],
        ], 'code', ['label'], true);

        $this->assertSame(
            [['code' => 'a', 'label' => 'one'], ['code' => 'b', 'label' => 'three']],
            $this->raw('SELECT code, label FROM ' . self::LINKS . ' ORDER BY code')
        );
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
            'browse' => [fn($query) => $query->browse(2)['has_more'], true],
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
    public function testBrowsePagesFilteredAndGroupedRows(string $builder): void
    {
        $names = fn($page) => array_map(fn($row) => is_array($row) ? $row['name'] : $row->name, $page['data']);
        $filtered = $this->items($builder)->where('score', '>', 10)->orderBy('score', 'DESC')->browse(2);
        $grouped = $this->items($builder)->select('name', 'COUNT(*) as total')->groupBy('name')
            ->havingRaw('COUNT(*) = ?', [1])->orderBy('name')->browse(3);

        $this->assertCount(2, $filtered['data']);
        $this->assertTrue($filtered['has_more']);
        $this->assertArrayNotHasKey('total', $filtered);
        $this->assertSame(['ann', 'bob', 'cid'], $names($grouped));
        $this->assertTrue($grouped['has_more']);
        $this->assertFalse($this->items($builder)->browse(5)['has_more']);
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
        $query = $this->items($builder)->select('name')->where('id', 1)->orderBy('id')->groupBy('name')->having('name', 'ann')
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
            fn($q) => $q->leftJoin(self::LINKS, fn($join) => $join->on('name', 'code')->where('label', 'a'))->crossJoin(self::STAMPED),
            fn($q) => $q->select('grp', 'score')->groupBy('grp', 'score')->groupBy(['name']),
            fn($q) => $q->where('id', 1)->union((clone $q)->orderBy('id')->limit(2))->unionAll(clone $q)->where('score', '>', 1)->limit(3),
            fn($q) => $q->omit('grp')->whereName('ann')->whereScore('>', 1)->whereGrp(null)->limit(3)->offset(2),
            fn($q) => $q->whereLike('name', 'a')->orWhereLike('name', 'B', true)->hold(),
            fn($q) => $q->selectRaw('grp, COUNT(*) as total')->groupBy('grp')->having('total', '>', 1)->havingRaw('MAX(score) < ?', [9], 'OR'),
            fn($q) => $q->selectRaw('grp, COUNT(*) as total')->where('id', 1)->orWhereRaw('score > ?', [1])->groupBy('grp')->having('total', 1)->orHaving('total', '>', 2)->orHavingRaw('MAX(score) < ?', [9]),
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
