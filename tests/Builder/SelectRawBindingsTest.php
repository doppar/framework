<?php

namespace Tests\Unit\Builder;

use PDO;
use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Builder as ModelBuilder;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Entity\Query\Builder as QueryBuilder;
use Phaseolies\DI\Container;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\MockContainer;

class SelectRawBindingsItem extends Model
{
    protected $table = 'items';
    protected $connection = 'default';
    protected $timeStamps = false;
}

#[AllowMockObjectsWithoutExpectations]
class SelectRawBindingsTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->pdo->exec('CREATE TABLE items (id INTEGER PRIMARY KEY, name TEXT, qty INTEGER)');
        $this->pdo->exec("INSERT INTO items (id, name, qty) VALUES (1, 'alpha', 5), (2, 'beta', 10)");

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
            : SelectRawBindingsItem::query();
    }

    /**
     * @param string $kind
     * @param string $expression
     * @param array $bindings
     * @return mixed
     */
    private function selectFirst(string $kind, string $expression, array $bindings): mixed
    {
        $row = $this->builder($kind)->selectRaw($expression, $bindings)->where('id', 1)->first();

        return $row instanceof Model ? $row->getAttributes()['value'] : $row['value'];
    }

    /**
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public static function values(): array
    {
        return [
            'plain string' => ['-x', 'alpha-x'],
            'single quote' => ["O'Brien", "alphaO'Brien"],
            'back-references' => ['$1 \\0 ${1}', 'alpha$1 \\0 ${1}'],
            'backslash' => ['C:\\temp\\', 'alphaC:\\temp\\'],
            'question mark' => ['what?', 'alphawhat?'],
            'numeric string' => ['007', 'alpha007'],
            'integer' => [42, 'alpha42'],
            'float' => [1.5, 'alpha1.5'],
            'stringable' => [new class implements \Stringable {
                public function __toString(): string
                {
                    return 'obj';
                }
            }, 'alphaobj'],
            'date' => [new \DateTimeImmutable('2026-12-03 10:20:30'), 'alpha2026-12-03 10:20:30'],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: mixed, 2: mixed}>
     */
    public static function buildersAndValues(): array
    {
        $cases = [];

        foreach (self::builders() as $builder => [$kind]) {
            foreach (self::values() as $name => [$value, $expected]) {
                $cases["{$builder}, {$name}"] = [$kind, $value, $expected];
            }
        }

        return $cases;
    }

    #[DataProvider('buildersAndValues')]
    public function testValueIsInsertedAsLiteral(string $kind, mixed $value, mixed $expected): void
    {
        $this->assertSame($expected, $this->selectFirst($kind, 'name || ? AS value', [$value]));
    }

    #[DataProvider('builders')]
    public function testQuestionMarkInsideValueIsNotReplacedAgain(string $kind): void
    {
        $this->assertSame('a?b', $this->selectFirst($kind, '? || ? AS value', ['a?', 'b']));
    }

    #[DataProvider('builders')]
    public function testQuestionMarksInsideLiteralsAreSkipped(string $kind): void
    {
        $this->assertSame('?-z-"?"', $this->selectFirst($kind, "'?' || '-' || ? || '-\"?\"' AS value", ['z']));
    }

    #[DataProvider('builders')]
    public function testNullAndBooleanValues(string $kind): void
    {
        $this->assertNull($this->selectFirst($kind, '? AS value', [null]));
        $this->assertSame(1, $this->selectFirst($kind, '? AS value', [true]));
        $this->assertSame(0, $this->selectFirst($kind, '? AS value', [false]));
    }

    #[DataProvider('builders')]
    public function testKeyedBindingsAreUsedInOrder(string $kind): void
    {
        $this->assertSame('a-b', $this->selectFirst($kind, "? || '-' || ? AS value", ['first' => 'a', 'second' => 'b']));
    }

    #[DataProvider('builders')]
    public function testSelectRawValuesDoNotDisturbWhereBindings(string $kind): void
    {
        $rows = $this->builder($kind)
            ->selectRaw('name || ? AS value', ['?'])
            ->where('qty', '>', 5)
            ->get();

        $this->assertCount(1, $rows);
    }

    #[DataProvider('builders')]
    public function testExpressionWithoutBindingsIsUnchanged(string $kind): void
    {
        $sql = $this->builder($kind)->selectRaw("COUNT(*) AS value, '?' AS mark")->toSql();

        $this->assertStringContainsString("COUNT(*) AS value, '?' AS mark", $sql);
    }

    #[DataProvider('builders')]
    public function testDoubledQuestionMarkIsLeftForPdo(string $kind): void
    {
        $sql = $this->builder($kind)->selectRaw('data ?? ? AS value', ['k'])->toSql();

        $this->assertStringContainsString("data ?? 'k' AS value", $sql);
    }

    #[DataProvider('builders')]
    public function testMorePlaceholdersThanBindingsIsRejected(string $kind): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('more placeholders than bindings');

        $this->builder($kind)->selectRaw('? || ? AS value', ['a']);
    }

    #[DataProvider('builders')]
    public function testFewerPlaceholdersThanBindingsIsRejected(string $kind): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('fewer placeholders than bindings');

        $this->builder($kind)->selectRaw('? AS value', ['a', 'b']);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function unsupportedValues(): array
    {
        return [
            'array' => [[1, 2]],
            'plain object' => [new \stdClass()],
            'infinity' => [INF],
            'not a number' => [NAN],
        ];
    }

    #[DataProvider('unsupportedValues')]
    public function testUnsupportedValueIsRejected(mixed $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Cannot bind a value of type');

        SelectRawBindingsItem::query()->selectRaw('? AS value', [$value]);
    }

    public function testMysqlBackslashEscapedLiteralIsSkipped(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('getAttribute')->willReturn('mysql');
        $pdo->method('quote')->willReturnCallback(fn(string $value) => "'" . addslashes($value) . "'");

        $sql = (new QueryBuilder($pdo, 'items'))
            ->selectRaw("CONCAT('it\\'s ?', ?, \"say \\\"?\\\"\") AS value", ['x'])
            ->toSql();

        $this->assertStringContainsString("CONCAT('it\\'s ?', 'x', \"say \\\"?\\\"\") AS value", $sql);
    }
}
