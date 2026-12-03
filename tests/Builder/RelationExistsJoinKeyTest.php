<?php

namespace Tests\Unit\Builder;

use PDO;
use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Attributes\SoftDeletes;
use Phaseolies\Database\Entity\Model;
use Phaseolies\DI\Container;
use PHPUnit\Framework\TestCase;
use Tests\Support\MockContainer;

class JoinKeyUser extends Model
{
    protected $table = 'users';
    protected $connection = 'default';
    protected $timeStamps = false;

    public function posts()
    {
        return $this->linkMany(JoinKeyPost::class, 'user_id', 'id');
    }

    public function roles()
    {
        return $this->bindToMany(JoinKeyRole::class, 'user_id', 'role_id', 'role_user');
    }

    public function friends()
    {
        return $this->bindToMany(JoinKeyUser::class, 'user_id', 'friend_id', 'friendships');
    }
}

class JoinKeyPost extends Model
{
    protected $table = 'posts';
    protected $connection = 'default';
    protected $timeStamps = false;

    public function author()
    {
        return $this->bindTo(JoinKeyUser::class, 'id', 'user_id');
    }

    public function comments()
    {
        return $this->linkMany(JoinKeyComment::class, 'post_id', 'id');
    }

    public function codedComments()
    {
        return $this->linkMany(JoinKeyComment::class, 'post_code', 'code');
    }
}

class JoinKeyComment extends Model
{
    protected $table = 'comments';
    protected $connection = 'default';
    protected $timeStamps = false;

    public function author()
    {
        return $this->bindTo(JoinKeyUser::class, 'id', 'user_id');
    }

    public function post()
    {
        return $this->bindTo(JoinKeyPost::class, 'id', 'post_id');
    }
}

class JoinKeyRole extends Model
{
    protected $table = 'roles';
    protected $connection = 'default';
    protected $timeStamps = false;
}

class JoinKeyCategory extends Model
{
    protected $table = 'categories';
    protected $connection = 'default';
    protected $timeStamps = false;

    public function children()
    {
        return $this->linkMany(JoinKeyCategory::class, 'parent_id', 'id');
    }

    public function parent()
    {
        return $this->bindTo(JoinKeyCategory::class, 'id', 'parent_id');
    }
}

#[SoftDeletes]
class JoinKeySoftFolder extends Model
{
    protected $table = 'folders';
    protected $connection = 'default';
    protected $timeStamps = false;

    public function children()
    {
        return $this->linkMany(JoinKeySoftFolder::class, 'parent_id', 'id');
    }
}

/**
 * Relationship existence subqueries join every step on that relation's own
 * keys, and alias a table whose name is already in use.
 *
 * After the first step of a dotted path, the join always used the previous
 * table's primary key, which is wrong for bindTo and for custom local keys.
 * A related table with the same name as the outer table, as in a
 * self-referencing relation, hid the outer table inside the subquery.
 */
class RelationExistsJoinKeyTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT)');
        $this->pdo->exec('CREATE TABLE posts (id INTEGER PRIMARY KEY, user_id INTEGER, code TEXT, title TEXT)');
        $this->pdo->exec('CREATE TABLE comments (id INTEGER PRIMARY KEY, post_id INTEGER, post_code TEXT, user_id INTEGER, body TEXT)');
        $this->pdo->exec('CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT)');
        $this->pdo->exec('CREATE TABLE role_user (user_id INTEGER, role_id INTEGER)');
        $this->pdo->exec('CREATE TABLE friendships (user_id INTEGER, friend_id INTEGER)');
        $this->pdo->exec('CREATE TABLE categories (id INTEGER PRIMARY KEY, parent_id INTEGER NULL, name TEXT)');
        $this->pdo->exec('CREATE TABLE folders (id INTEGER PRIMARY KEY, parent_id INTEGER NULL, name TEXT, deleted_at TEXT NULL)');

        $this->pdo->exec("INSERT INTO users (id, name) VALUES (1, 'Ann'), (2, 'Ben'), (3, 'Cal'), (4, 'Dee')");

        // Post ids deliberately differ from the ids of the users and
        // comments they link to, so joining on the wrong key finds nothing
        $this->pdo->exec("INSERT INTO posts (id, user_id, code, title) VALUES
            (10, 1, 'P-A', 'first'),
            (20, 2, 'P-B', 'second'),
            (30, 3, 'P-C', 'third'),
            (40, 2, 'P-D', 'fourth')");

        // Comment 1 on post 10 by Cal, comment 2 on post 30 by Cal,
        // comment 3 on post 20 by Ann, comment 4 on post 40 by a deleted user
        $this->pdo->exec("INSERT INTO comments (id, post_id, post_code, user_id, body) VALUES
            (1, 10, 'P-A', 3, 'great'),
            (2, 30, 'P-C', 3, 'meh'),
            (3, 20, 'P-B', 1, 'nice'),
            (4, 40, 'P-D', 999, 'orphan')");

        $this->pdo->exec("INSERT INTO roles (id, name) VALUES (1, 'admin'), (2, 'editor')");
        $this->pdo->exec('INSERT INTO role_user (user_id, role_id) VALUES (3, 1), (1, 2)');
        $this->pdo->exec('INSERT INTO friendships (user_id, friend_id) VALUES (1, 2), (2, 3)');

        // 1 -> 2 -> 3, and 4 stands alone
        $this->pdo->exec("INSERT INTO categories (id, parent_id, name) VALUES
            (1, NULL, 'root'),
            (2, 1, 'child'),
            (3, 2, 'grandchild'),
            (4, NULL, 'lonely')");

        // Folder 2's only child is trashed
        $this->pdo->exec("INSERT INTO folders (id, parent_id, name, deleted_at) VALUES
            (1, NULL, 'docs', NULL),
            (2, NULL, 'tmp', NULL),
            (3, 1, 'api', NULL),
            (4, 2, 'old', '2026-01-01 00:00:00')");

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

    public function testNestedPathJoinsBindToOnItsForeignKey(): void
    {
        $this->assertSame(
            [10, 30],
            $this->ids(JoinKeyPost::query()->present('comments.author', fn($q) => $q->where('name', 'Cal'))->get())
        );
    }

    public function testNestedWhereLinkedJoinsBindToOnItsForeignKey(): void
    {
        $this->assertSame([10, 30], $this->ids(JoinKeyPost::query()->whereLinked('comments.author', 'name', 'Cal')->get()));
        $this->assertSame([20], $this->ids(JoinKeyPost::query()->whereLinked('comments.author', 'name', 'Ann')->get()));
    }

    public function testNestedAbsentJoinsBindToOnItsForeignKey(): void
    {
        $this->assertSame([40], $this->ids(JoinKeyPost::query()->absent('comments.author')->get()));
    }

    public function testNestedPathUsesCustomLocalKeyAfterFirstStep(): void
    {
        $this->assertSame(
            [1, 3],
            $this->ids(JoinKeyUser::query()->present('posts.codedComments', fn($q) => $q->whereIn('body', ['great', 'meh']))->get())
        );
    }

    public function testNestedPathThroughBindToThenManyToMany(): void
    {
        $this->assertSame(
            [10, 30],
            $this->ids(JoinKeyPost::query()->present('comments.author.roles', fn($q) => $q->where('name', 'admin'))->get())
        );
        $this->assertSame(
            [20],
            $this->ids(JoinKeyPost::query()->present('comments.author.roles', fn($q) => $q->where('name', 'editor'))->get())
        );
    }

    public function testSearchThroughNestedBindTo(): void
    {
        $this->assertSame([20], $this->ids(JoinKeyPost::query()->search(['title', 'comments.author.name'], 'Ann')->get()));
    }

    public function testOrdinaryPathsAreNotAliased(): void
    {
        $sql = JoinKeyPost::query()->present('comments.author', fn($q) => $q->where('name', 'Cal'))->toSql();

        $this->assertStringNotContainsString('_sub', $sql);
        $this->assertStringContainsString('`users`.`id` = `comments`.`user_id`', $sql);
    }

    public function testSelfReferencingLinkMany(): void
    {
        $this->assertSame([1, 2], $this->ids(JoinKeyCategory::query()->present('children')->get()));
        $this->assertSame([3, 4], $this->ids(JoinKeyCategory::query()->absent('children')->get()));
        $this->assertSame([2], $this->ids(JoinKeyCategory::query()->whereLinked('children', 'name', 'grandchild')->get()));
    }

    public function testSelfReferencingBindTo(): void
    {
        $this->assertSame([2, 3], $this->ids(JoinKeyCategory::query()->present('parent')->get()));
        $this->assertSame([3], $this->ids(JoinKeyCategory::query()->whereLinked('parent', 'name', 'child')->get()));
    }

    public function testNestedSelfReferencingPath(): void
    {
        $this->assertSame([1], $this->ids(JoinKeyCategory::query()->present('children.children')->get()));
        $this->assertSame([2, 3, 4], $this->ids(JoinKeyCategory::query()->absent('children.children')->get()));
    }

    public function testNestedPathReturningToTheOuterTable(): void
    {
        $this->assertSame([1, 2, 3], $this->ids(JoinKeyUser::query()->present('posts.author')->get()));
        $this->assertSame([2], $this->ids(JoinKeyUser::query()->whereLinked('posts.author', 'name', 'Ben')->get()));
    }

    public function testSelfReferencingManyToMany(): void
    {
        $this->assertSame([1, 2], $this->ids(JoinKeyUser::query()->present('friends')->get()));
        $this->assertSame([2], $this->ids(JoinKeyUser::query()->whereLinked('friends', 'name', 'Cal')->get()));
    }

    public function testAliasedTableKeepsColumnsQualifiedWithItsOwnName(): void
    {
        $this->assertSame(
            [1],
            $this->ids(JoinKeyCategory::query()->present('children', fn($q) => $q->where('categories.name', 'child'))->get())
        );
        $this->assertSame(
            [2],
            $this->ids(JoinKeyCategory::query()->present('children', fn($q) => $q->whereIn('name', ['grandchild']))->get())
        );
    }

    public function testAliasedTableStillSkipsTrashedRows(): void
    {
        $this->assertSame([1], $this->ids(JoinKeySoftFolder::query()->present('children')->get()));
        $this->assertSame([1, 2], $this->ids(JoinKeySoftFolder::query()->present('children', fn($q) => $q->withTrashed())->get()));
        $this->assertSame([2, 3], $this->ids(JoinKeySoftFolder::query()->absent('children')->get()));
    }

    public function testAliasedOuterTableReference(): void
    {
        $this->assertSame(
            [10, 30],
            $this->ids(JoinKeyPost::query()->from('posts as p')->select('p.*')->whereLinked('comments.author', 'name', 'Cal')->get())
        );
    }
}
