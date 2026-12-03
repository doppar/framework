<?php

namespace Tests\Unit\Builder;

use PDO;
use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Builder as ModelBuilder;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Entity\Query\Builder as QueryBuilder;
use Phaseolies\DI\Container;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\MockContainer;

class RawClauseBindingOrderItem extends Model
{
    protected $table = 'items';
    protected $primaryKey = 'id';
    protected $connection = 'default';
    protected $timeStamps = false;
    protected $creatable = ['name', 'cat', 'qty'];
}

/**
 * Values are bound in the order their placeholders appear in the SQL:
 * WHERE, then GROUP BY, then ORDER BY.
 *
 * The raw ORDER BY and GROUP BY values used to be bound before the WHERE
 * values, so they landed in the WHERE placeholders.
 */
class RawClauseBindingOrderTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->pdo->exec('CREATE TABLE items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT,
            cat TEXT,
            qty INTEGER DEFAULT 0
        )');

        $this->pdo->exec("INSERT INTO items (name, cat, qty) VALUES
            ('alpha', 'a', 5),
            ('beta', 'a', 10),
            ('gamma', 'b', 15),
            ('delta', 'b', 20),
            ('epsilon', 'c', 25)");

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
            ? new QueryBuilder($this->pdo, 'items')
            : RawClauseBindingOrderItem::query();
    }

    /**
     * @param iterable $rows
     * @param string $column
     * @return array<int, string>
     */
    private function column(iterable $rows, string $column): array
    {
        $values = [];

        foreach ($rows as $row) {
            $values[] = (string) ($row instanceof Model ? $row->getAttributes()[$column] : $row[$column]);
        }

        return $values;
    }

    #[DataProvider('builders')]
    public function testOrderByRawBindingsFollowWhereBindings(string $kind): void
    {
        $rows = $this->builder($kind)
            ->where('cat', 'b')
            ->orderByRaw('CASE WHEN name = ? THEN 0 ELSE 1 END, id', ['delta'])
            ->get();

        $this->assertSame(['delta', 'gamma'], $this->column($rows, 'name'));
    }

    #[DataProvider('builders')]
    public function testOrderByRawBindingsWithSeveralWhereBindings(string $kind): void
    {
        $rows = $this->builder($kind)
            ->where('qty', '>', 5)
            ->whereIn('cat', ['a', 'b'])
            ->orderByRaw('CASE WHEN name = ? THEN 0 WHEN name = ? THEN 1 ELSE 2 END', ['gamma', 'beta'])
            ->get();

        $this->assertSame(['gamma', 'beta', 'delta'], $this->column($rows, 'name'));
    }

    #[DataProvider('builders')]
    public function testFirstBindsOrderByRawAfterWhere(string $kind): void
    {
        $row = $this->builder($kind)
            ->where('cat', 'a')
            ->orderByRaw('CASE WHEN name = ? THEN 0 ELSE 1 END', ['beta'])
            ->first();

        $this->assertNotNull($row);
        $this->assertSame(['beta'], $this->column([$row], 'name'));
    }

    #[DataProvider('builders')]
    public function testGroupByRawBindingsFollowWhereBindings(string $kind): void
    {
        $rows = $this->builder($kind)
            ->select('MIN(name) AS first_name', 'COUNT(*) AS total')
            ->where('qty', '>', 5)
            ->groupByRaw('cat || ?', ['-x'])
            ->orderByRaw('first_name')
            ->get();

        $this->assertSame(['beta', 'delta', 'epsilon'], $this->column($rows, 'first_name'));
        $this->assertSame(['1', '2', '1'], $this->column($rows, 'total'));
    }

    #[DataProvider('builders')]
    public function testGroupByRawThenOrderByRawBindingsKeepSqlOrder(string $kind): void
    {
        $rows = $this->builder($kind)
            ->select('cat', 'COUNT(*) AS total')
            ->where('qty', '>=', 10)
            ->groupByRaw('cat || ?', [''])
            ->orderByRaw('CASE WHEN cat = ? THEN 0 ELSE 1 END, cat', ['c'])
            ->get();

        $this->assertSame(['c', 'a', 'b'], $this->column($rows, 'cat'));
    }

    #[DataProvider('builders')]
    public function testCountWithGroupByRawBindings(string $kind): void
    {
        $count = $this->builder($kind)
            ->where('qty', '>', 5)
            ->groupByRaw('cat || ?', ['-x'])
            ->count();

        $this->assertSame(3, $count);
    }

    #[DataProvider('builders')]
    public function testUpdateIgnoresOrderByRawBindings(string $kind): void
    {
        $updated = $this->builder($kind)
            ->where('cat', 'a')
            ->orderByRaw('CASE WHEN name = ? THEN 0 ELSE 1 END', ['beta'])
            ->update(['qty' => 99]);

        $this->assertTrue($updated);
        $this->assertSame(
            ['alpha' => 99, 'beta' => 99, 'gamma' => 15, 'delta' => 20, 'epsilon' => 25],
            $this->pdo->query('SELECT name, qty FROM items ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR)
        );
    }

    #[DataProvider('builders')]
    public function testDeleteIgnoresOrderByRawBindings(string $kind): void
    {
        $deleted = $this->builder($kind)
            ->where('cat', 'b')
            ->orderByRaw('CASE WHEN name = ? THEN 0 ELSE 1 END', ['gamma'])
            ->delete();

        $this->assertTrue($deleted);
        $this->assertSame(
            ['alpha', 'beta', 'epsilon'],
            $this->pdo->query('SELECT name FROM items ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)
        );
    }

    public function testDebugBindingsMatchPlaceholderOrder(): void
    {
        $debug = RawClauseBindingOrderItem::query()
            ->where('cat', 'b')
            ->groupByRaw('cat || ?', ['-g'])
            ->orderByRaw('CASE WHEN name = ? THEN 0 ELSE 1 END', ['delta'])
            ->debug();

        $this->assertSame(['b', '-g', 'delta'], $debug['bindings']);
    }
}
