<?php

namespace Tests\Unit\Builder;

use PDO;
use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Model;
use Phaseolies\DI\Container;
use PHPUnit\Framework\TestCase;
use Tests\Support\MockContainer;

class EmbedCountUser extends Model
{
    protected $table = 'users';
    protected $connection = 'default';
    protected $timeStamps = false;

    public function posts()
    {
        return $this->linkMany(EmbedCountPost::class, 'user_id', 'id');
    }

    public function codedPosts()
    {
        return $this->linkMany(EmbedCountPost::class, 'user_code', 'code');
    }

    public function codedProfile()
    {
        return $this->linkOne(EmbedCountProfile::class, 'user_code', 'code');
    }
}

class EmbedCountPost extends Model
{
    protected $table = 'posts';
    protected $connection = 'default';
    protected $timeStamps = false;

    public function author()
    {
        return $this->bindTo(EmbedCountUser::class, 'id', 'user_id');
    }

    public function comments()
    {
        return $this->linkMany(EmbedCountComment::class, 'post_id', 'id');
    }
}

class EmbedCountProfile extends Model
{
    protected $table = 'profiles';
    protected $connection = 'default';
    protected $timeStamps = false;
}

class EmbedCountComment extends Model
{
    protected $table = 'comments';
    protected $connection = 'default';
    protected $timeStamps = false;
}

/**
 * embedCount() matches each count to its model by the relation's local key.
 *
 * Counts are grouped by the related foreign key, which holds the local key
 * value, but were looked up by the model's primary key. That gave wrong
 * counts for a custom local key and for every bindTo relation.
 */
class EmbedCountLocalKeyTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, code INTEGER NULL, name TEXT)');
        $this->pdo->exec('CREATE TABLE posts (id INTEGER PRIMARY KEY, user_id INTEGER NULL, user_code INTEGER NULL, published INTEGER)');
        $this->pdo->exec('CREATE TABLE profiles (id INTEGER PRIMARY KEY, user_code INTEGER)');
        $this->pdo->exec('CREATE TABLE comments (id INTEGER PRIMARY KEY, post_id INTEGER)');

        // Each code is another user's id, so a lookup by primary key finds
        // a count, just the wrong one
        $this->pdo->exec("INSERT INTO users (id, code, name) VALUES
            (1, 2, 'Ann'),
            (2, 3, 'Ben'),
            (3, 1, 'Cal'),
            (4, NULL, 'Dee')");

        // By code: Ann (2) has posts 1 and 2, Ben (3) has post 3.
        // By id: Ann has posts 1 and 3, Ben post 2, post 4 has no author,
        // post 5 points at a user that does not exist
        $this->pdo->exec('INSERT INTO posts (id, user_id, user_code, published) VALUES
            (1, 1, 2, 1),
            (2, 2, 2, 0),
            (3, 1, 3, 1),
            (4, NULL, NULL, 1),
            (5, 99, NULL, 0)');

        $this->pdo->exec('INSERT INTO profiles (id, user_code) VALUES (1, 3)');
        $this->pdo->exec('INSERT INTO comments (id, post_id) VALUES (1, 1), (2, 1), (3, 3)');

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
     * @param string $attribute
     * @return array<int, int>
     */
    private function counts(iterable $models, string $attribute): array
    {
        $counts = [];

        foreach ($models as $model) {
            $counts[(int) $model->id] = $model->{$attribute};
        }

        ksort($counts);

        return $counts;
    }

    public function testLinkManyWithCustomLocalKey(): void
    {
        $users = EmbedCountUser::query()->embedCount('codedPosts')->get();

        $this->assertSame([1 => 2, 2 => 1, 3 => 0, 4 => 0], $this->counts($users, 'codedPosts_count'));
    }

    public function testLinkOneWithCustomLocalKey(): void
    {
        $users = EmbedCountUser::query()->embedCount('codedProfile')->get();

        $this->assertSame([1 => 0, 2 => 1, 3 => 0, 4 => 0], $this->counts($users, 'codedProfile_count'));
    }

    public function testBindTo(): void
    {
        $posts = EmbedCountPost::query()->embedCount('author')->get();

        $this->assertSame([1 => 1, 2 => 1, 3 => 1, 4 => 0, 5 => 0], $this->counts($posts, 'author_count'));
    }

    public function testCustomLocalKeyWithConstraint(): void
    {
        $users = EmbedCountUser::query()
            ->embedCount(['codedPosts' => fn($q) => $q->where('published', 1)])
            ->get();

        $this->assertSame([1 => 1, 2 => 1, 3 => 0, 4 => 0], $this->counts($users, 'codedPosts_count'));
    }

    public function testDefaultKeysAreUnchanged(): void
    {
        $users = EmbedCountUser::query()->embedCount('posts')->get();

        $this->assertSame([1 => 2, 2 => 1, 3 => 0, 4 => 0], $this->counts($users, 'posts_count'));
    }

    public function testSeveralCountsOnOneQuery(): void
    {
        $users = EmbedCountUser::query()->embedCount(['posts', 'codedPosts'])->get();

        $this->assertSame([1 => 2, 2 => 1, 3 => 0, 4 => 0], $this->counts($users, 'posts_count'));
        $this->assertSame([1 => 2, 2 => 1, 3 => 0, 4 => 0], $this->counts($users, 'codedPosts_count'));
    }

    public function testNestedCountThroughCustomLocalKey(): void
    {
        $users = EmbedCountUser::query()->embed('codedPosts')->embedCount('codedPosts.comments')->get();

        $counts = [];
        foreach ($users as $user) {
            foreach ($user->codedPosts as $post) {
                $counts[(int) $post->id] = $post->comments_count;
            }
        }
        ksort($counts);

        $this->assertSame([1 => 2, 2 => 0, 3 => 1], $counts);
    }

    public function testEagerLoadingSkipsModelsWithoutALocalKey(): void
    {
        $posts = EmbedCountPost::query()->embed('author')->get();

        $authors = [];
        foreach ($posts as $post) {
            $authors[(int) $post->id] = $post->author?->name;
        }
        ksort($authors);

        $this->assertSame([1 => 'Ann', 2 => 'Ben', 3 => 'Ann', 4 => null, 5 => null], $authors);
    }

    public function testFirstUsesTheLocalKey(): void
    {
        $user = EmbedCountUser::query()->where('id', 2)->embedCount('codedPosts')->first();

        $this->assertSame(1, $user->codedPosts_count);
    }
}
