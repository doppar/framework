<?php

namespace Tests\Unit\Builder;

use PDO;
use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Model;
use Phaseolies\DI\Container;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\MockContainer;

class NestedWhereLinkedAuthor extends Model
{
    protected $table = 'authors';
    protected $connection = 'default';
    protected $timeStamps = false;

    public function posts()
    {
        return $this->linkMany(NestedWhereLinkedPost::class, 'author_id', 'id');
    }
}

class NestedWhereLinkedPost extends Model
{
    protected $table = 'posts';
    protected $connection = 'default';
    protected $timeStamps = false;

    public function comments()
    {
        return $this->linkMany(NestedWhereLinkedComment::class, 'post_id', 'id');
    }
}

class NestedWhereLinkedComment extends Model
{
    protected $table = 'comments';
    protected $connection = 'default';
    protected $timeStamps = false;
}

/**
 * The dotted form of whereLinked() validates its operator and column and
 * binds its value, exactly like the flat form.
 *
 * It used to paste the operator into the SQL unchecked, so an operator such
 * as "= 'x' OR 1=1 OR 'a' =" injected SQL into the EXISTS subquery.
 */
class NestedWhereLinkedOperatorTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->pdo->exec('CREATE TABLE authors (id INTEGER PRIMARY KEY, name TEXT)');
        $this->pdo->exec('CREATE TABLE posts (id INTEGER PRIMARY KEY, author_id INTEGER, title TEXT)');
        $this->pdo->exec('CREATE TABLE comments (id INTEGER PRIMARY KEY, post_id INTEGER, body TEXT NULL, likes INTEGER)');

        $this->pdo->exec("INSERT INTO authors (id, name) VALUES (1, 'Ann'), (2, 'Ben'), (3, 'Cal')");
        $this->pdo->exec("INSERT INTO posts (id, author_id, title) VALUES (1, 1, 'p1'), (2, 2, 'p2'), (3, 3, 'p3')");
        $this->pdo->exec("INSERT INTO comments (id, post_id, body, likes) VALUES
            (1, 1, 'nice', 5),
            (2, 2, 'O''Brien was here', 1),
            (3, 2, NULL, 9)");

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
     * @param iterable $models
     * @return array<int, int>
     */
    private function ids(iterable $models): array
    {
        $ids = [];

        foreach ($models as $model) {
            $ids[] = (int) $model->id;
        }

        sort($ids);

        return $ids;
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function injectedOperators(): array
    {
        return [
            'boolean injection' => ["= 'zzz' OR 1=1 OR 'a' ="],
            'comment injection' => ['= 1) OR 1=1 --'],
            'stacked statement' => ['=; DROP TABLE authors; --'],
            'unknown operator' => ['=='],
        ];
    }

    #[DataProvider('injectedOperators')]
    public function testNestedFormRejectsInvalidOperator(string $operator): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Invalid comparison operator');

        NestedWhereLinkedAuthor::query()->whereLinked('posts.comments', 'body', $operator, 'x');
    }

    #[DataProvider('injectedOperators')]
    public function testFlatAndNestedFormsRejectTheSameOperators(string $operator): void
    {
        foreach (['posts', 'posts.comments'] as $relation) {
            try {
                NestedWhereLinkedAuthor::query()->whereLinked($relation, 'id', $operator, 1);
                $this->fail("whereLinked('{$relation}') accepted operator \"{$operator}\".");
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('Invalid comparison operator', $e->getMessage());
            }
        }
    }

    public function testNestedFormRejectsInvalidColumn(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        NestedWhereLinkedAuthor::query()->whereLinked('posts.comments', 'body = body OR 1', '=', 1);
    }

    public function testInjectedOperatorNeverReachesTheDatabase(): void
    {
        try {
            NestedWhereLinkedAuthor::query()
                ->whereLinked('posts.comments', 'body', "= 'zzz' OR 1=1 OR 'a' =", 'a')
                ->get();
        } catch (\InvalidArgumentException) {
        }

        $this->assertSame([], $this->ids(NestedWhereLinkedAuthor::query()->whereLinked('posts.comments', 'body', 'zzz')->get()));
    }

    public function testValueIsBoundNotInlined(): void
    {
        $query = NestedWhereLinkedAuthor::query()->whereLinked('posts.comments', 'body', "O'Brien was here");

        $this->assertStringNotContainsString('Brien', $query->toSql());
        $this->assertSame([2], $this->ids($query->get()));
    }

    /**
     * @return array<string, array{0: string, 1: mixed, 2: array<int, int>}>
     */
    public static function validOperators(): array
    {
        return [
            'equals' => ['=', 5, [1]],
            'greater than' => ['>', 4, [1, 2]],
            'not equal' => ['!=', 5, [2]],
            'lowercase like' => ['like', 'O%', [2]],
            'padded operator' => ['  >=  ', 9, [2]],
        ];
    }

    #[DataProvider('validOperators')]
    public function testNestedFormAcceptsValidOperators(string $operator, mixed $value, array $expected): void
    {
        $column = is_int($value) ? 'likes' : 'body';

        $this->assertSame(
            $expected,
            $this->ids(NestedWhereLinkedAuthor::query()->whereLinked('posts.comments', $column, $operator, $value)->get())
        );
    }

    public function testNestedFormKeepsInListSupport(): void
    {
        $this->assertSame(
            [1, 2],
            $this->ids(NestedWhereLinkedAuthor::query()->whereLinked('posts.comments', 'likes', 'IN', [5, 9])->get())
        );
    }

    public function testNullValueMatchesNullColumns(): void
    {
        $this->assertSame([2], $this->ids(NestedWhereLinkedAuthor::query()->whereLinked('posts.comments', 'body', null)->get()));
    }

    public function testNestedFormMatchesEquivalentPresentQuery(): void
    {
        $linked = NestedWhereLinkedAuthor::query()->whereLinked('posts.comments', 'likes', '>', 1);
        $present = NestedWhereLinkedAuthor::query()->present('posts.comments', fn($q) => $q->where('likes', '>', 1));

        $this->assertSame($present->toSql(), $linked->toSql());
        $this->assertSame([1, 2], $this->ids($linked->get()));
    }
}
