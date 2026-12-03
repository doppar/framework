<?php

namespace Tests\Unit\Builder;

use PDO;
use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Model;
use Phaseolies\DI\Container;
use PHPUnit\Framework\TestCase;
use Tests\Support\MockContainer;

class AbsentCallbackUser extends Model
{
    protected $table = 'users';
    protected $connection = 'default';
    protected $timeStamps = false;

    public function posts()
    {
        return $this->linkMany(AbsentCallbackPost::class, 'user_id', 'id');
    }

    public function roles()
    {
        return $this->bindToMany(AbsentCallbackRole::class, 'user_id', 'role_id', 'role_user');
    }
}

class AbsentCallbackPost extends Model
{
    protected $table = 'posts';
    protected $connection = 'default';
    protected $timeStamps = false;

    public function comments()
    {
        return $this->linkMany(AbsentCallbackComment::class, 'post_id', 'id');
    }
}

class AbsentCallbackComment extends Model
{
    protected $table = 'comments';
    protected $connection = 'default';
    protected $timeStamps = false;
}

class AbsentCallbackRole extends Model
{
    protected $table = 'roles';
    protected $connection = 'default';
    protected $timeStamps = false;
}

class AbsentCallbackTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT)');
        $this->pdo->exec('CREATE TABLE posts (id INTEGER PRIMARY KEY, user_id INTEGER, title TEXT, published INTEGER)');
        $this->pdo->exec('CREATE TABLE comments (id INTEGER PRIMARY KEY, post_id INTEGER, approved INTEGER)');
        $this->pdo->exec('CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT)');
        $this->pdo->exec('CREATE TABLE role_user (user_id INTEGER, role_id INTEGER)');

        // Ann has a published and a draft post, Ben only a draft, Cal none
        $this->pdo->exec("INSERT INTO users (id, name) VALUES (1, 'Ann'), (2, 'Ben'), (3, 'Cal')");
        $this->pdo->exec("INSERT INTO posts (id, user_id, title, published) VALUES
            (1, 1, 'hello', 1),
            (2, 1, 'wip', 0),
            (3, 2, 'idea', 0)");

        // Only Ann's draft has an approved comment
        $this->pdo->exec('INSERT INTO comments (id, post_id, approved) VALUES (1, 2, 1), (2, 3, 0)');

        $this->pdo->exec("INSERT INTO roles (id, name) VALUES (1, 'admin'), (2, 'editor')");
        $this->pdo->exec('INSERT INTO role_user (user_id, role_id) VALUES (1, 1), (2, 2)');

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

    public function testIfNotExistsAppliesTheCallback(): void
    {
        $this->assertSame(
            [2, 3],
            $this->ids(AbsentCallbackUser::query()->ifNotExists('posts', fn($q) => $q->where('published', 1))->get())
        );
    }

    public function testAbsentAppliesTheCallback(): void
    {
        $this->assertSame(
            [2, 3],
            $this->ids(AbsentCallbackUser::query()->absent('posts', fn($q) => $q->where('published', 1))->get())
        );
    }

    public function testAbsentWithoutCallbackIsUnchanged(): void
    {
        $this->assertSame([3], $this->ids(AbsentCallbackUser::query()->absent('posts')->get()));
        $this->assertSame([3], $this->ids(AbsentCallbackUser::query()->ifNotExists('posts')->get()));
    }

    public function testOrAbsentAppliesTheCallback(): void
    {
        $this->assertSame(
            [1, 3],
            $this->ids(
                AbsentCallbackUser::query()
                    ->where('name', 'Ann')
                    ->orAbsent('posts', fn($q) => $q->where('published', 0))
                    ->get()
            )
        );
    }

    public function testOrInsideTheCallbackStaysInsideTheSubquery(): void
    {
        $this->assertSame(
            [3],
            $this->ids(
                AbsentCallbackUser::query()
                    ->absent('posts', fn($q) => $q->where('published', 1)->orWhere('title', 'idea'))
                    ->get()
            )
        );
    }

    public function testAbsentAndPresentWithTheSameCallbackAreComplements(): void
    {
        $callback = fn($q) => $q->where('published', 1);

        $present = $this->ids(AbsentCallbackUser::query()->present('posts', $callback)->get());
        $absent = $this->ids(AbsentCallbackUser::query()->absent('posts', $callback)->get());

        $this->assertSame([1], $present);
        $this->assertSame([1, 2, 3], $this->ids(AbsentCallbackUser::query()->get()));
        $this->assertSame([], array_values(array_intersect($present, $absent)));
        $this->assertCount(3, array_merge($present, $absent));
    }

    public function testAbsentAppliesTheCallbackOnNestedPaths(): void
    {
        $this->assertSame(
            [2, 3],
            $this->ids(AbsentCallbackUser::query()->absent('posts.comments', fn($q) => $q->where('approved', 1))->get())
        );
    }

    public function testAbsentAppliesTheCallbackOnManyToMany(): void
    {
        $this->assertSame(
            [2, 3],
            $this->ids(AbsentCallbackUser::query()->absent('roles', fn($q) => $q->where('name', 'admin'))->get())
        );
    }
}
