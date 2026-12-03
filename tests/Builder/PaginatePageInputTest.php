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
use Phaseolies\Utilities\Paginator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PaginatePageInputItem extends Model
{
    protected $table = 'items';
    protected $connection = 'default';
    protected $timeStamps = false;
}

/**
 * paginate() accepts only a positive integer page from the request and
 * falls back to page 1 for anything else.
 *
 * The raw "page" value was used as is: "abc" threw a TypeError, "0" or a
 * negative number gave a negative OFFSET, and current_page came back as a
 * string. cursorPaginate() also trusted its cursor and per-page values.
 */
class PaginatePageInputTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->pdo->exec('CREATE TABLE items (id INTEGER PRIMARY KEY, name TEXT)');
        $this->pdo->exec("INSERT INTO items (id, name) VALUES (1, 'a'), (2, 'b'), (3, 'c'), (4, 'd'), (5, 'e')");

        foreach (['connections' => ['default' => $this->pdo], 'transactions' => []] as $property => $value) {
            (new \ReflectionProperty(Database::class, $property))->setValue(null, $value);
        }

        $this->withRequest([]);
    }

    protected function tearDown(): void
    {
        foreach (['connections', 'transactions'] as $property) {
            (new \ReflectionProperty(Database::class, $property))->setValue(null, []);
        }

        Container::forgetInstance();
    }

    /**
     * @param array $input
     * @return void
     */
    private function withRequest(array $input): void
    {
        $container = new Container();
        Container::setInstance($container);

        $request = new Request($input, $input, [], [], [], ['REQUEST_URI' => '/items', 'HTTP_HOST' => 'example.test']);

        $container->bind('request', fn() => $request);
        $container->bind('url', fn() => new UrlGenerator());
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
            ? (new QueryBuilder($this->pdo, 'items'))->orderBy('id')
            : PaginatePageInputItem::query()->orderBy('id');
    }

    /**
     * @param array $page
     * @return array<int, int>
     */
    private function ids(array $page): array
    {
        return array_map(fn($row) => (int) ($row instanceof Model ? $row->id : $row['id']), $page['data']);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function invalidPages(): array
    {
        return [
            'text' => ['abc'],
            'zero' => ['0'],
            'negative' => ['-1'],
            'decimal' => ['2.5'],
            'numeric prefix' => ['2abc'],
            'empty string' => [''],
            'array' => [['2']],
            'integer overflow' => ['99999999999999999999999'],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: mixed}>
     */
    public static function buildersAndInvalidPages(): array
    {
        $cases = [];

        foreach (self::builders() as $builder => [$kind]) {
            foreach (self::invalidPages() as $name => [$page]) {
                $cases["{$builder}, {$name}"] = [$kind, $page];
            }
        }

        return $cases;
    }

    #[DataProvider('buildersAndInvalidPages')]
    public function testInvalidPageFallsBackToFirstPage(string $kind, mixed $page): void
    {
        $this->withRequest(['page' => $page]);

        $result = $this->builder($kind)->paginate(2);

        $this->assertSame(1, $result['current_page']);
        $this->assertSame([1, 2], $this->ids($result));
        $this->assertSame(1, $result['from']);
        $this->assertSame(2, $result['to']);
        $this->assertNull($result['previous_page_url']);
    }

    #[DataProvider('builders')]
    public function testMissingPageIsFirstPage(string $kind): void
    {
        $result = $this->builder($kind)->paginate(2);

        $this->assertSame(1, $result['current_page']);
        $this->assertSame([1, 2], $this->ids($result));
    }

    #[DataProvider('builders')]
    public function testValidPageIsReturnedAsInteger(string $kind): void
    {
        $this->withRequest(['page' => '2']);

        $result = $this->builder($kind)->paginate(2);

        $this->assertSame(2, $result['current_page']);
        $this->assertSame(3, $result['last_page']);
        $this->assertSame([3, 4], $this->ids($result));
        $this->assertSame(3, $result['from']);
        $this->assertSame(4, $result['to']);
        $this->assertSame(5, $result['total']);
        $this->assertStringEndsWith('/items', $result['path']);
        $this->assertSame("{$result['path']}?page=3", $result['next_page_url']);
        $this->assertSame("{$result['path']}?page=1", $result['previous_page_url']);
    }

    #[DataProvider('builders')]
    public function testLastPageCountsOnlyItsRows(string $kind): void
    {
        $this->withRequest(['page' => 3]);

        $result = $this->builder($kind)->paginate(2);

        $this->assertSame([5], $this->ids($result));
        $this->assertSame(5, $result['from']);
        $this->assertSame(5, $result['to']);
        $this->assertNull($result['next_page_url']);
    }

    #[DataProvider('builders')]
    public function testPagePastTheEndIsEmpty(string $kind): void
    {
        $this->withRequest(['page' => '50']);

        $result = $this->builder($kind)->paginate(2);

        $this->assertSame(50, $result['current_page']);
        $this->assertSame(3, $result['last_page']);
        $this->assertSame([], $result['data']);
        $this->assertSame(0, $result['from']);
        $this->assertSame(0, $result['to']);
        $this->assertNull($result['next_page_url']);
    }

    #[DataProvider('builders')]
    public function testHugePageDoesNotReachTheDatabase(string $kind): void
    {
        $this->withRequest(['page' => (string) PHP_INT_MAX]);

        $result = $this->builder($kind)->paginate(2);

        $this->assertSame(PHP_INT_MAX, $result['current_page']);
        $this->assertSame([], $result['data']);
    }

    #[DataProvider('builders')]
    public function testEmptyResult(string $kind): void
    {
        $this->pdo->exec('DELETE FROM items');

        $result = $this->builder($kind)->paginate(2);

        $this->assertSame(1, $result['current_page']);
        $this->assertSame(1, $result['last_page']);
        $this->assertSame(0, $result['total']);
        $this->assertSame(0, $result['from']);
        $this->assertSame(0, $result['to']);
    }

    #[DataProvider('builders')]
    public function testNonPositivePerPageFallsBackToDefault(string $kind): void
    {
        $result = $this->builder($kind)->paginate(0);

        $this->assertSame(15, $result['per_page']);
        $this->assertSame([1, 2, 3, 4, 5], $this->ids($result));
    }

    public function testPaginatorRecognisesTheFirstPage(): void
    {
        $this->withRequest(['page' => '1']);

        $paginator = new Paginator(PaginatePageInputItem::query()->orderBy('id')->paginate(2));

        $this->assertTrue($paginator->onFirstPage());
        $this->assertTrue($paginator->hasMorePages());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidCursors(): array
    {
        return [
            'array value' => [base64_encode(json_encode(['v' => [1, 2]]))],
            'object value' => [base64_encode(json_encode(['v' => ['a' => 1]]))],
            'not an object' => [base64_encode(json_encode(5))],
            'not json' => [base64_encode('not json')],
            'not base64' => ['%%%'],
        ];
    }

    #[DataProvider('invalidCursors')]
    public function testInvalidCursorStartsFromTheBeginning(string $cursor): void
    {
        $result = PaginatePageInputItem::query()->cursorPaginate(2, 'id', 'asc', $cursor);

        $this->assertSame([1, 2], array_map(fn($item) => (int) $item->id, $result['data']));
    }

    public function testValidCursorContinuesAfterIt(): void
    {
        $first = PaginatePageInputItem::query()->cursorPaginate(2);
        $second = PaginatePageInputItem::query()->cursorPaginate(2, 'id', 'asc', $first['next_cursor']);

        $this->assertSame([3, 4], array_map(fn($item) => (int) $item->id, $second['data']));
    }

    public function testCursorNonPositivePerPageFallsBackToDefault(): void
    {
        $result = PaginatePageInputItem::query()->cursorPaginate(-5);

        $this->assertSame(15, $result['per_page']);
        $this->assertCount(5, $result['data']);
        $this->assertFalse($result['has_more']);
    }
}
