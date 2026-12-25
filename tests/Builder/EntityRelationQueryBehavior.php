<?php

namespace Tests\Unit\Builder;

use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Attributes\SoftDeletes;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Entity\Query\Builder as QueryBuilder;
use Tests\Support\Database\ModelQueryDriverTestCase;

class RelationQueryUser extends Model
{
    protected $table = 'dpr_rel_users';
    protected $connection = 'default';
    protected $timeStamps = false;
    protected $creatable = ['name', 'team', 'boss_id'];

    public function posts()
    {
        return $this->linkMany(RelationQueryPost::class, 'user_id', 'id');
    }

    public function livePosts()
    {
        return $this->linkMany(RelationQueryPost::class, 'user_id', 'id')->where('live', 1);
    }

    public function newestPosts()
    {
        return $this->linkMany(RelationQueryPost::class, 'user_id', 'id')->orderBy('id', 'DESC')->limit(2);
    }

    public function newestPost()
    {
        return $this->linkOne(RelationQueryPost::class, 'user_id', 'id')->orderBy('id', 'DESC');
    }

    public function postsNamedLikeTeam()
    {
        return $this->linkMany(RelationQueryPost::class, 'user_id', 'id')->where('title', $this->team);
    }

    public function tags()
    {
        return $this->bindToMany(RelationQueryTag::class, 'user_id', 'tag_id', 'dpr_rel_user_tag');
    }

    public function redTags()
    {
        return $this->bindToMany(RelationQueryTag::class, 'user_id', 'tag_id', 'dpr_rel_user_tag')->where('name', 'red');
    }

    public function staff()
    {
        return $this->linkMany(RelationQueryUser::class, 'boss_id', 'id');
    }

    public function staffOfX()
    {
        return $this->linkMany(RelationQueryUser::class, 'boss_id', 'id')->where('team', 'x');
    }

    public function shout()
    {
        return strtoupper($this->name);
    }
}

class RelationQueryPost extends Model
{
    protected $table = 'dpr_rel_posts';
    protected $connection = 'default';
    protected $creatable = ['user_id', 'title', 'live', 'views'];

    public function user()
    {
        return $this->bindTo(RelationQueryUser::class, 'id', 'user_id');
    }

    public function comments()
    {
        return $this->linkMany(RelationQueryComment::class, 'post_id', 'id');
    }
}

class RelationQueryComment extends Model
{
    protected $table = 'dpr_rel_comments';
    protected $connection = 'default';
    protected $timeStamps = false;
    protected $creatable = ['post_id', 'body'];
}

#[SoftDeletes]
class RelationQueryTag extends Model
{
    protected $table = 'dpr_rel_tags';
    protected $connection = 'default';
    protected $timeStamps = false;
    protected $creatable = ['name'];
}

class RelationQueryPlain extends Model
{
    protected $table = 'dpr_rel_plain';
    protected $connection = 'default';
    protected $timeStamps = false;
    protected $creatable = ['code'];
}

abstract class EntityRelationQueryDriverTestCase extends ModelQueryDriverTestCase
{
    protected function tableDefinitions(): array
    {
        return [
            'dpr_rel_users' => [
                ['name' => 'id', 'type' => 'id'],
                ['name' => 'name', 'type' => 'string'],
                ['name' => 'team', 'type' => 'string', 'nullable' => true],
                ['name' => 'boss_id', 'type' => 'integer', 'nullable' => true],
            ],
            'dpr_rel_posts' => [
                ['name' => 'id', 'type' => 'id'],
                ['name' => 'user_id', 'type' => 'integer', 'nullable' => true],
                ['name' => 'title', 'type' => 'string'],
                ['name' => 'live', 'type' => 'integer', 'default' => 0],
                ['name' => 'views', 'type' => 'integer', 'default' => 0],
                ['name' => 'created_at', 'type' => 'datetime', 'nullable' => true],
                ['name' => 'updated_at', 'type' => 'datetime', 'nullable' => true],
            ],
            'dpr_rel_comments' => [
                ['name' => 'id', 'type' => 'id'],
                ['name' => 'post_id', 'type' => 'integer'],
                ['name' => 'body', 'type' => 'string'],
            ],
            'dpr_rel_tags' => [
                ['name' => 'id', 'type' => 'id'],
                ['name' => 'name', 'type' => 'string'],
                ['name' => 'deleted_at', 'type' => 'datetime', 'nullable' => true],
            ],
            'dpr_rel_user_tag' => [
                ['name' => 'id', 'type' => 'id'],
                ['name' => 'user_id', 'type' => 'integer'],
                ['name' => 'tag_id', 'type' => 'integer'],
                ['name' => 'name', 'type' => 'string', 'nullable' => true],
                ['name' => 'active', 'type' => 'boolean', 'nullable' => true],
            ],
            'dpr_rel_plain' => [
                ['name' => 'code', 'type' => 'string'],
            ],
        ];
    }

    protected function seedData(): array
    {
        $post = fn($user, $title, $live) => ['user_id' => $user, 'title' => $title, 'live' => $live, 'created_at' => '2020-01-01 00:00:00'];
        $link = fn($user, $tag) => ['user_id' => $user, 'tag_id' => $tag];

        return [
            'dpr_rel_users' => [
                ['name' => 'ann', 'team' => 'p1', 'boss_id' => null],
                ['name' => 'bob', 'team' => 'x', 'boss_id' => 1],
                ['name' => 'cid', 'team' => 'p5', 'boss_id' => 1],
                ['name' => 'dee', 'team' => 'x', 'boss_id' => 3],
            ],
            'dpr_rel_posts' => [
                $post(1, 'p1', 1), $post(1, 'p2', 0), $post(1, 'p3', 1), $post(2, 'p4', 0),
                $post(3, 'p5', 1), $post(3, 'p1', 0), $post(3, 'p7', 1),
            ],
            'dpr_rel_comments' => [
                ['post_id' => 1, 'body' => 'c1'],
                ['post_id' => 2, 'body' => 'c2'],
                ['post_id' => 4, 'body' => 'c3'],
            ],
            'dpr_rel_tags' => [
                ['name' => 'red', 'deleted_at' => null],
                ['name' => 'blue', 'deleted_at' => null],
                ['name' => 'old', 'deleted_at' => '2020-01-01 00:00:00'],
            ],
            'dpr_rel_user_tag' => [$link(1, 1), $link(1, 2), $link(1, 3), $link(2, 2)],
        ];
    }

    private function column(iterable $models, string $column): array
    {
        $values = [];

        foreach ($models as $model) {
            $values[] = $model->{$column};
        }

        return $values;
    }

    private function perUser($query, string $relation, string $column): array
    {
        $result = [];

        foreach ($query->orderBy('id')->get() as $user) {
            $result[$user->name] = $this->column($user->getRelation($relation), $column);
        }

        return $result;
    }

    private function rows(string $table): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
    }

    public function testConditionsOfARelationMethodApplyHoweverItIsRead(): void
    {
        $expected = ['ann' => ['p1', 'p3'], 'bob' => [], 'cid' => ['p5', 'p7'], 'dee' => []];

        $this->assertSame($expected, $this->perUser(RelationQueryUser::query()->embed('livePosts'), 'livePosts', 'title'));
        $this->assertSame(['p1', 'p3'], $this->column(RelationQueryUser::find(1)->livePosts, 'title'));
        $this->assertSame(['ann', 'cid'], $this->column(RelationQueryUser::query()->present('livePosts')->orderBy('id')->get(), 'name'));
        $this->assertSame(['bob', 'dee'], $this->column(RelationQueryUser::query()->absent('livePosts')->orderBy('id')->get(), 'name'));
        $this->assertSame([2, 0, 2, 0], $this->column(RelationQueryUser::query()->embedCount('livePosts')->orderBy('id')->get(), 'livePosts_count'));
        $this->assertSame(['ann'], $this->column(RelationQueryUser::query()->present('livePosts.comments')->get(), 'name'));
        $this->assertSame('p3', RelationQueryUser::query()->embed('newestPost')->find(1)->newestPost->title);
    }

    public function testManyToManyConditionsApplyHoweverItIsRead(): void
    {
        $this->assertSame(['red'], $this->column(RelationQueryUser::find(1)->redTags, 'name'));
        $this->assertSame(['red'], $this->column(RelationQueryUser::query()->embed('redTags')->find(1)->redTags, 'name'));
        $this->assertSame([1, 0, 0, 0], $this->column(RelationQueryUser::query()->embedCount('redTags')->orderBy('id')->get(), 'redTags_count'));
        $this->assertSame(['ann'], $this->column(RelationQueryUser::query()->present('redTags')->get(), 'name'));
        $this->assertEquals(1, RelationQueryUser::find(1)->redTags->first()->pivot->tag_id);
    }

    public function testASelfReferencingRelationKeepsItsConditions(): void
    {
        $this->assertSame(['ann', 'cid'], $this->column(RelationQueryUser::query()->present('staffOfX')->orderBy('id')->get(), 'name'));
        $this->assertSame(['ann'], $this->column(RelationQueryUser::query()->present('staff.staffOfX')->get(), 'name'));
        $this->assertSame(
            ['ann'],
            $this->column(RelationQueryUser::query()->present('staff', fn($query) => $query->where('dpr_rel_users.name', 'bob'))->get(), 'name')
        );
    }

    public function testARelationThatUsesItsModelIsLoadedPerModel(): void
    {
        $this->assertSame(
            ['ann' => ['p1'], 'bob' => [], 'cid' => ['p5'], 'dee' => []],
            $this->perUser(RelationQueryUser::query()->embed('postsNamedLikeTeam'), 'postsNamedLikeTeam', 'title')
        );
    }

    public function testHavingFiltersParentsByTheirRelatedRows(): void
    {
        $names = fn($query) => $this->column($query->orderBy('id')->get(), 'name');
        $many = fn($q) => $q->havingRaw('COUNT(*) > ?', [1]);

        $this->assertSame(['ann', 'cid'], $names(RelationQueryUser::query()->present('posts', $many)));
        $this->assertSame(['bob', 'dee'], $names(RelationQueryUser::query()->absent('posts', $many)));
        $this->assertSame(['bob'], $names(RelationQueryUser::query()->present('posts', fn($q) => $q->havingRaw('COUNT(*) < 2'))));
        $this->assertSame(['ann'], $names(RelationQueryUser::query()->present('tags', $many)));
        $this->assertSame(['ann'], $names(RelationQueryUser::query()->present('staff', $many)));
        $this->assertSame(['ann'], $names(RelationQueryUser::query()->present('posts.comments', $many)));
        $this->assertSame(['ann'], $names(RelationQueryUser::query()->where('name', 'ann')->present('livePosts', $many)->where('team', 'p1')));

        $byLive = fn($q) => $q->selectRaw('live, COUNT(*) as total')->where('title', '!=', 'p9')->groupBy('live')->having('total', '>', 1)->having('live', 1);
        $this->assertSame(['ann', 'cid'], $names(RelationQueryUser::query()->present('posts', $byLive)));
        $this->assertSame(['cid'], $names(RelationQueryUser::query()->present('staff', fn($q) => $q->groupBy('team')->having('name', 'dee'))));
        $this->assertSame(2, RelationQueryUser::query()->present('posts', $byLive)->count());
    }

    public function testHavingOnALoadedRelation(): void
    {
        $filter = fn($q) => $q->selectRaw('user_id, live, COUNT(*) as total')->groupBy('user_id')->groupBy('live')->having('total', '>', 1);

        $this->assertSame(
            ['ann' => [1], 'bob' => [], 'cid' => [1], 'dee' => []],
            array_map(fn($live) => array_map('intval', $live), $this->perUser(RelationQueryUser::query()->embed('posts', $filter), 'posts', 'live'))
        );
        $this->assertSame(1, RelationQueryUser::find(1)->posts()->groupBy('live')->havingRaw('COUNT(*) > 1')->count());
    }

    public function testHavingIsRefusedWhereItCannotBeApplied(): void
    {
        $calls = [
            fn() => RelationQueryUser::query()->embedCount('posts', fn($q) => $q->havingRaw('COUNT(*) > 1'))->get(),
            fn() => RelationQueryUser::query()->groupBy('team')->havingRaw('COUNT(*) > 1')->withHooks()->update(['team' => 'z']),
            fn() => RelationQueryUser::query()->groupBy('team')->havingRaw('COUNT(*) > 1')->withHooks()->delete(),
            fn() => RelationQueryUser::query()->groupBy('team')->havingRaw('COUNT(*) > 1')->purge(1, 2),
            fn() => RelationQueryUser::query()->groupBy('team')->havingRaw('COUNT(*) > 1')->chunkById(1, fn() => null),
        ];

        foreach ($calls as $index => $call) {
            try {
                $call();
                $this->fail("Call {$index} ignored having().");
            } catch (\LogicException $e) {
                $this->assertStringContainsString('having()', $e->getMessage());
            }
        }

        $this->assertSame(4, $this->rows('dpr_rel_users'));
        $this->assertSame(0, RelationQueryUser::where('team', 'z')->count());
    }

    public function testJoinConditionsWithValuesWorkInsideRelations(): void
    {
        $names = fn($query) => $this->column($query->orderBy('id')->get(), 'name');
        $commented = fn($body) => fn($q) => $q
            ->join('dpr_rel_comments', fn($join) => $join->on('dpr_rel_comments.post_id', 'dpr_rel_posts.id')->where('dpr_rel_comments.body', $body))
            ->where('dpr_rel_posts.title', '!=', 'p9');

        $this->assertSame(['ann'], $names(RelationQueryUser::query()->where('team', 'p1')->present('posts', $commented('c1'))));
        $this->assertSame(['bob'], $names(RelationQueryUser::query()->present('posts', $commented('c3'))));
        $this->assertSame(['ann', 'cid', 'dee'], $names(RelationQueryUser::query()->absent('posts', $commented('c3'))));
        $this->assertSame(['ann'], $names(RelationQueryUser::query()->present('staff.posts', $commented('c3'))));

        $tagged = fn($q) => $q->join('dpr_rel_plain', fn($join) => $join->where('dpr_rel_tags.name', 'red'), type: 'left')->where('dpr_rel_tags.name', 'blue');
        $this->assertSame(['ann', 'bob'], $names(RelationQueryUser::query()->present('tags', $tagged)));

        $this->assertSame(
            ['ann' => ['p1'], 'bob' => [], 'cid' => [], 'dee' => []],
            $this->perUser(RelationQueryUser::query()->embed('posts', fn($q) => $commented('c1')($q)->select('dpr_rel_posts.*')), 'posts', 'title')
        );
        $this->assertSame(1, RelationQueryUser::query()->orderBy('id')->embedCount('posts', $commented('c2'))->first()->posts_count);
    }

    public function testALimitAppliesToEachParent(): void
    {
        $this->assertSame(
            ['ann' => ['p3', 'p2'], 'bob' => ['p4'], 'cid' => ['p7', 'p1'], 'dee' => []],
            $this->perUser(RelationQueryUser::query()->embed('newestPosts'), 'newestPosts', 'title')
        );
        $this->assertSame(
            ['ann' => ['p2'], 'bob' => [], 'cid' => ['p1'], 'dee' => []],
            $this->perUser(
                RelationQueryUser::query()->embed('posts:id,title', fn($query) => $query->orderBy('id')->offset(1)->limit(1)),
                'posts',
                'title'
            )
        );
        $this->assertSame(
            ['ann' => ['blue'], 'bob' => ['blue'], 'cid' => [], 'dee' => []],
            $this->perUser(RelationQueryUser::query()->embed('tags', fn($query) => $query->orderBy('name')->limit(1)), 'tags', 'name')
        );
        $this->assertArrayNotHasKey('doppar_row', RelationQueryUser::query()->embed('newestPosts')->get()->first()->newestPosts->first()->getAttributes());
    }

    public function testAnOrConditionStaysInsideTheRelation(): void
    {
        $this->assertSame(['p2'], $this->column(
            RelationQueryUser::query()->embed('posts', fn($query) => $query->orWhere('title', 'p2'))->find(1)->posts,
            'title'
        ));
        $this->assertSame(['p1', 'p3'], $this->column(
            RelationQueryUser::query()
                ->embed('livePosts', fn($query) => $query->where('title', 'p1')->orWhere('title', 'p2')->orWhere('title', 'p3'))
                ->find(1)->livePosts,
            'title'
        ));
        $this->assertSame(['ann'], $this->column(
            RelationQueryUser::query()->present('livePosts', fn($query) => $query->where('title', 'p1')->orWhere('title', 'p2'))->get(),
            'name'
        ));
    }

    public function testColumnsSharedWithThePivotTableMeanTheRelatedModel(): void
    {
        $tags = fn($constraint) => $this->column(RelationQueryUser::query()->embed('tags', $constraint)->find(1)->tags, 'name');

        $this->assertSame(['blue'], $tags(fn($query) => $query->where('id', 2)));
        $this->assertSame(['blue'], $tags(fn($query) => $query->where(fn($nested) => $nested->where('name', 'blue')->orWhere('id', 9))));
        $this->assertSame(['red', 'blue'], $tags(fn($query) => $query->orderBy('name', 'DESC')));
        $this->assertSame(['red', 'blue'], $tags(fn($query) => $query->where('dpr_rel_user_tag.user_id', 1)->where('tag_id', '>', 0)->orderBy('id')));
        $this->assertSame(['red', 'blue', 'old'], $tags(fn($query) => $query->withTrashed()->orderBy('id')));
        $this->assertSame(1, RelationQueryUser::query()->embedCount('tags', fn($query) => $query->where('name', 'red'))->find(1)->tags_count);
        $this->assertSame(3, RelationQueryUser::query()->embedCount('tags', fn($query) => $query->withTrashed()->orderBy('name'))->find(1)->tags_count);
    }

    public function testNestedRelationsSurviveInAnyOrder(): void
    {
        foreach ([['posts.comments', 'posts'], ['posts', 'posts.comments']] as $relations) {
            $post = RelationQueryUser::query()->embed($relations)->find(1)->posts->first();

            $this->assertTrue($post->relationLoaded('comments'));
            $this->assertSame(['c1'], $this->column($post->comments, 'body'));
        }
    }

    private function seedViews(): void
    {
        foreach ([1 => 10, 2 => 20, 3 => 33, 4 => 5, 5 => 7, 6 => 0, 7 => 8] as $id => $views) {
            $this->pdo->exec("UPDATE dpr_rel_posts SET views = {$views} WHERE id = {$id}");
        }
    }

    public function testAggregatesOfARelationAreEmbedded(): void
    {
        $this->seedViews();
        $users = RelationQueryUser::query()
            ->embedSum('posts', 'views')
            ->embedAvg('posts', 'views')
            ->embedMin('posts', 'views')
            ->embedMax('posts', 'views')
            ->embedCount('posts')
            ->orderBy('id')
            ->get();

        $this->assertSame([63.0, 5.0, 15.0, 0.0], $this->column($users, 'posts_sum_views'));
        $this->assertSame([21.0, 5.0, 5.0, null], $this->column($users, 'posts_avg_views'));
        $this->assertSame([10.0, 5.0, 0.0, null], $this->column($users, 'posts_min_views'));
        $this->assertSame([33.0, 5.0, 8.0, null], $this->column($users, 'posts_max_views'));
        $this->assertSame([3, 1, 3, 0], $this->column($users, 'posts_count'));
        $this->assertFalse($users->first()->relationLoaded('posts'));
    }

    public function testEmbeddedAggregatesKeepTextAndDates(): void
    {
        $user = RelationQueryUser::query()->embedMax('posts', 'title')->embedMin('posts', 'created_at')->find(1);

        $this->assertSame('p3', $user->posts_max_title);
        $this->assertStringStartsWith('2020-01-01 00:00:00', (string) $user->posts_min_created_at);
    }

    public function testEmbeddedAggregatesFollowConditions(): void
    {
        $this->seedViews();
        $live = fn($query) => $query->where('live', 1);
        $sums = fn($query, $column = 'posts_sum_views') => $this->column($query->orderBy('id')->get(), $column);

        $this->assertSame([43.0, 0.0, 15.0, 0.0], $sums(RelationQueryUser::query()->embedSum('posts', 'views', $live)));
        $this->assertSame([43.0, 0.0, 15.0, 0.0], $sums(RelationQueryUser::query()->embedSum(['posts' => $live], 'views')));
        $this->assertSame([43.0, 0.0, 15.0, 0.0], $sums(RelationQueryUser::query()->embedSum(['posts'], 'views', $live)));
        $this->assertSame([43.0, 0.0, 15.0, 0.0], $sums(RelationQueryUser::query()->embedSum('livePosts', 'views'), 'livePosts_sum_views'));
        $this->assertSame([2, 0, 2, 0], $sums(RelationQueryUser::query()->embedCount(['posts'], $live), 'posts_count'));
        $this->assertSame([10.0, 0.0, 0.0, 0.0], $sums(RelationQueryUser::query()->embedSum(
            'posts',
            'views',
            fn($query) => $query->join('dpr_rel_comments', 'dpr_rel_comments.post_id', 'dpr_rel_posts.id')->where('body', 'c1')
        )));
    }

    public function testAggregatesOfSeveralRelationsAndColumns(): void
    {
        $this->seedViews();
        $user = RelationQueryUser::query()
            ->embedSum(['posts', 'livePosts'], 'views')
            ->embedSum('posts', 'live')
            ->find(1);

        $this->assertSame([63.0, 43.0, 2.0], [$user->posts_sum_views, $user->livePosts_sum_views, $user->posts_sum_live]);
    }

    public function testAggregatesOfOtherRelationTypes(): void
    {
        $this->seedViews();

        $user = RelationQueryUser::query()->embedMax('tags', 'name')->embedMax('tags', 'id')->embedMax('tags', 'dpr_rel_user_tag.tag_id')->find(1);
        $this->assertSame(['red', 2.0, 2.0], [$user->tags_max_name, $user->tags_max_id, $user->tags_max_tag_id]);
        $this->assertSame('ann', RelationQueryPost::query()->embedMax('user', 'name')->find(1)->user_max_name);
        $this->assertSame(5.0, RelationQueryUser::query()->embedSum('staff', 'id')->find(1)->staff_sum_id);

        $user = RelationQueryUser::query()->embedMax('posts.comments', 'body')->find(1);
        $this->assertSame(['c1', 'c2', null], $this->column($user->posts, 'comments_max_body'));
    }

    public function testEmbeddedAggregatesIgnoreAColumnSelection(): void
    {
        $user = RelationQueryUser::query()->embedCount('posts:id,title')->embedSum('posts:id,title', 'live')->find(1);

        $this->assertSame([3, 2.0], [$user->posts_count, $user->posts_sum_live]);
    }

    public function testEmbeddedAggregatesAreNotChangesOfTheModel(): void
    {
        $user = RelationQueryUser::query()->embedCount('posts')->embedSum('posts', 'live')->find(1);
        $this->assertSame([], $user->getDirtyAttributes());

        $user->name = 'eve';
        $this->assertTrue($user->save());
        $this->assertSame([3, 2.0], [$user->posts_count, $user->posts_sum_live]);
        $this->assertSame('eve', RelationQueryUser::find(1)->name);
    }

    public function testEmbeddedAggregatesRefuseUnsafeColumns(): void
    {
        foreach (['embedSum', 'embedAvg', 'embedMin', 'embedMax'] as $method) {
            try {
                RelationQueryUser::query()->{$method}('posts', 'views) FROM dpr_rel_posts --');
                $this->fail("{$method}() accepted an unsafe column");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function names($query): array
    {
        return $this->column($query->orderBy('id')->get(), 'name');
    }

    public function testRawAlternativesStayInsideTheirRelation(): void
    {
        $either = fn($query) => $query->whereRaw('title = ?', ['p2'])->orWhereRaw('title = ?', ['p4']);

        $this->assertSame(['ann', 'bob'], $this->names(RelationQueryUser::query()->present('posts', $either)));
        $this->assertSame([1, 1, 0, 0], $this->column(
            RelationQueryUser::query()->embedCount('posts', $either)->orderBy('id')->get(),
            'posts_count'
        ));
        $this->assertSame(['p2'], $this->column($either(RelationQueryUser::find(1)->posts())->get(), 'title'));
        $this->assertSame(['red'], $this->names(
            RelationQueryTag::query()->whereRaw('name = ?', ['red'])->orWhereRaw('name = ?', ['old'])
        ));
    }

    public function testARelationCanBeGroupedBySeveralColumns(): void
    {
        $pairs = fn($query) => $query->groupBy('user_id', 'live')->havingRaw('COUNT(*) > ?', [1]);

        $this->assertSame(['ann', 'cid'], $this->names(RelationQueryUser::query()->present('posts', $pairs)));
        $this->assertSame(2, RelationQueryUser::find(1)->posts()->groupBy('user_id', 'live')->count());
        $this->assertSame(['ann', 'cid'], $this->names(
            RelationQueryUser::query()->whereIn('id', $pairs(RelationQueryPost::query()->select('user_id')))
        ));
    }

    public function testAUnionOfModelsKeepsTheirScopes(): void
    {
        $tags = fn() => RelationQueryTag::query();

        $this->assertSame(1, $tags()->where('name', 'old')->union($tags()->where('name', 'old'))->withTrashed()->count()
            + $tags()->withTrashed()->where('name', 'old')->union($tags()->where('name', 'old'))->count());
        $this->assertSame(['old'], $this->names($tags()->withTrashed()->union($tags())->onlyTrashed()));
        $this->assertSame(['old', 'red'], array_values(array_unique($this->names(
            $tags()->withTrashed()->union($tags())->onlyTrashed()->union($tags()->where('name', 'red'))->orderBy('name')
        ))));

        $posts = RelationQueryUser::find(1)->posts()->union(RelationQueryUser::find(2)->posts());
        $this->assertSame(['p1', 'p2', 'p3', 'p4'], $this->column($posts->orderBy('title')->get(), 'title'));
    }

    public function testRelationsWorkOnTheModelsOfAUnion(): void
    {
        $users = fn() => RelationQueryUser::query()->where('name', 'ann')->union(RelationQueryUser::query()->where('name', 'dee'));

        $loaded = $users()->embed('posts')->embedCount('posts')->orderBy('id')->get();
        $this->assertSame([3, 0], $this->column($loaded, 'posts_count'));
        $this->assertCount(3, $loaded[0]->posts);
        $this->assertCount(3, RelationQueryUser::query()->embed('posts')->where('name', 'ann')->union($users())->orderBy('id')->first()->posts);
        $this->assertSame(['ann'], $this->names($users()->present('posts')));
        $this->assertSame(['dee'], $this->names($users()->absent('posts')));
        $this->assertSame(['ann'], $this->names($users()->whereExists(
            RelationQueryPost::query()->union(RelationQueryPost::query())->whereColumn('dpr_rel_posts.user_id', 'dpr_rel_users.id')
        )));

        $seen = [];
        $users()->chunk(1, function ($models) use (&$seen) {
            array_push($seen, ...$this->column($models, 'name'));
        });
        $users()->chunkById(1, function ($models) use (&$seen) {
            array_push($seen, ...$this->column($models, 'name'));
        });
        $this->assertSame(['ann', 'dee', 'ann', 'dee'], $seen);
        $this->assertSame('dee', $users()->cursorPaginate(1, 'id', 'desc')['data'][0]->name);
    }

    public function testAUnionIsRefusedWhereItCannotBeApplied(): void
    {
        $union = fn($query) => $query->union(RelationQueryPost::query());
        $calls = [
            fn() => RelationQueryUser::query()->embed('posts', $union)->get(),
            fn() => RelationQueryUser::query()->embedCount('posts', $union)->get(),
            fn() => RelationQueryUser::query()->present('posts', $union)->get(),
            fn() => RelationQueryUser::query()->present('staff.posts', $union)->get(),
            fn() => RelationQueryUser::query()->union(RelationQueryUser::query())->withHooks()->update(['team' => 'z']),
            fn() => RelationQueryUser::query()->union(RelationQueryUser::query())->withHooks()->delete(),
            fn() => RelationQueryTag::query()->union(RelationQueryTag::query())->restore(),
        ];

        foreach ($calls as $index => $call) {
            try {
                $call();
                $this->fail("Call {$index} accepted a union.");
            } catch (\LogicException $e) {
                $this->assertStringContainsString('union()', $e->getMessage());
            }
        }
    }

    public function testAGroupedUnionShowsAValueOfEveryType(): void
    {
        $links = fn() => (new QueryBuilder($this->pdo, 'dpr_rel_user_tag'));
        $links()->where('user_id', 1)->update(['active' => true]);
        $rows = $links()->unionAll($links())->groupBy('user_id')->orderBy('user_id')->get()->all();

        $this->assertTrue((bool) $rows[0]['active']);
        $this->assertSame(1, (int) $rows[0]['user_id']);
    }

    public function testAColumnCanBeComparedWithASubquery(): void
    {
        $live = RelationQueryPost::query()->select('user_id')->where('live', 1);

        $this->assertSame(['ann', 'cid'], $this->names(RelationQueryUser::query()->whereIn('id', $live)));
        $this->assertSame(['bob', 'dee'], $this->names(RelationQueryUser::query()->whereNotIn('id', $live)));
        $this->assertSame(['ann', 'bob', 'cid'], $this->names(RelationQueryUser::query()->where('name', 'bob')->orWhereIn('id', $live)));
        $this->assertSame(['bob', 'dee'], $this->names(RelationQueryUser::query()->where('name', 'bob')->orWhereNotIn('id', $live)));
        $this->assertSame(['ann'], $this->names(
            RelationQueryUser::query()->where('team', 'p1')->whereIn('id', $live)->where('name', 'ann')
        ));
        $this->assertSame(['ann'], $this->names(RelationQueryUser::query()->whereIn('id', new QueryBuilder($this->pdo, 'dpr_rel_posts')
            ->select('user_id')->where('title', 'p2'))));
    }

    public function testASubqueryIsCopiedWhenItIsAdded(): void
    {
        $posts = RelationQueryPost::query()->select('user_id')->where('live', 1);
        $users = RelationQueryUser::query()->whereIn('id', $posts);
        $posts->where('title', 'none');

        $this->assertSame(['ann', 'cid'], $this->names($users));
        $this->assertSame(2, $users->count());
        $this->assertCount(1, $users->paginate(1)['data']);
    }

    public function testSubqueriesKeepTheirOwnClauses(): void
    {
        $newest = RelationQueryPost::query()->select('user_id')->orderBy('id', 'DESC')->limit(1);
        $busy = RelationQueryPost::query()->select('user_id')->groupBy('user_id')->havingRaw('COUNT(*) > ?', [2]);
        $commented = RelationQueryPost::query()->select('user_id')
            ->join('dpr_rel_comments', fn($join) => $join->on('dpr_rel_comments.post_id', 'dpr_rel_posts.id')->where('body', 'c3'));
        $tags = RelationQueryTag::query()->select('id');

        $this->assertSame(['cid'], $this->names(RelationQueryUser::query()->whereIn('id', $newest)));
        $this->assertSame(['ann', 'cid'], $this->names(RelationQueryUser::query()->whereIn('id', $busy)));
        $this->assertSame(['bob'], $this->names(RelationQueryUser::query()->whereIn('id', $commented)));
        $this->assertSame(2, RelationQueryTag::query()->whereIn('id', $tags)->count());
        $this->assertSame(3, (new QueryBuilder($this->pdo, 'dpr_rel_user_tag'))->whereIn('tag_id', $tags)->count());
        $this->assertSame(['p1', 'p2', 'p3'], $this->column(RelationQueryPost::query()
            ->whereIn('id', RelationQueryUser::find(1)->posts()->select('id'))->orderBy('id')->get(), 'title'));
    }

    public function testRowsCanBeFilteredByWhatASubqueryFinds(): void
    {
        $live = fn() => RelationQueryPost::query()->whereColumn('dpr_rel_posts.user_id', 'dpr_rel_users.id')->where('live', 1);

        $this->assertSame(['ann', 'cid'], $this->names(RelationQueryUser::query()->whereExists($live())));
        $this->assertSame(['bob', 'dee'], $this->names(RelationQueryUser::query()->whereNotExists($live())));
        $this->assertSame(['ann', 'cid', 'dee'], $this->names(RelationQueryUser::query()->where('name', 'dee')->orWhereExists($live())));
        $this->assertSame(['ann', 'bob', 'dee'], $this->names(RelationQueryUser::query()->where('name', 'ann')->orWhereNotExists($live())));
        $this->assertSame(['cid'], $this->names(RelationQueryUser::query()->where('boss_id', 1)->where(
            fn($query) => $query->whereExists($live())->orWhere('name', 'none')
        )->where('team', 'p5')));

        $rows = (new QueryBuilder($this->pdo, 'dpr_rel_users'))->whereExists($live())->orderBy('id')->get()->all();
        $this->assertSame(['ann', 'cid'], array_column($rows, 'name'));
    }

    public function testTwoColumnsCanBeCompared(): void
    {
        $titles = fn($query) => $this->column($query->orderBy('dpr_rel_posts.id')->get(), 'title');
        $posts = fn() => RelationQueryPost::query()->join('dpr_rel_users', 'dpr_rel_users.id', 'dpr_rel_posts.user_id')->select('title');

        $this->assertSame(['p1', 'p5'], $titles($posts()->whereColumn('title', 'team')));
        $this->assertSame(['p1', 'p2', 'p5'], $titles($posts()->where('title', 'p2')->orWhereColumn('title', '=', 'team')));
        $this->assertSame(['ann', 'bob', 'cid'], $this->names(
            RelationQueryUser::query()->present('posts', fn($query) => $query->whereColumn('user_id', '<', 'id'))
        ));
    }

    public function testSubqueriesFollowARelationThatRenamesItsTable(): void
    {
        $posts = fn() => RelationQueryPost::query()->whereColumn('dpr_rel_posts.user_id', 'dpr_rel_users.id');
        $staff = fn($callback) => $this->names(RelationQueryUser::query()->present('staff', $callback));

        $this->assertSame(['ann'], $staff(fn($query) => $query->whereExists($posts())));
        $this->assertSame(['cid'], $staff(fn($query) => $query->whereNotExists($posts())));
        $this->assertSame(['ann'], $staff(fn($query) => $query->where(fn($nested) => $nested->whereExists($posts()))));
        $this->assertSame(['ann'], $staff(fn($query) => $query->whereIn('id', RelationQueryPost::query()->select('user_id'))));
        $this->assertSame(['ann'], $staff(fn($query) => $query->present('posts')));
        $this->assertSame(['ann'], $staff(fn($query) => $query->present('staff')));
        $this->assertSame(['ann', 'cid'], $staff(fn($query) => $query->absent('staff')));
        $this->assertSame(['ann'], $staff(fn($query) => $query->present('posts.comments')));
        $this->assertSame(['ann'], $staff(fn($query) => $query->present('tags')));
    }

    public function testRowsCanBeChangedByWhatTheirOwnTableHolds(): void
    {
        $bosses = fn() => RelationQueryUser::query()->select('boss_id')->whereNotNull('boss_id');

        $this->assertTrue(RelationQueryUser::query()->whereIn('id', $bosses())->update(['team' => 'boss']));
        $this->assertSame(['ann', 'cid'], $this->names(RelationQueryUser::query()->where('team', 'boss')));

        $this->assertTrue(RelationQueryUser::query()->present('staff')->update(['team' => 'chief']));
        $this->assertSame(['ann', 'cid'], $this->names(RelationQueryUser::query()->where('team', 'chief')));

        RelationQueryUser::query()->whereIn('id', $bosses())->orderBy('id', 'DESC')->limit(1)->update(['team' => 'last']);
        $this->assertSame(['cid'], $this->names(RelationQueryUser::query()->where('team', 'last')));

        $this->assertTrue(RelationQueryUser::query()->whereNotIn('id', $bosses())->delete());
        $this->assertSame(['ann', 'cid'], $this->names(RelationQueryUser::query()));

        RelationQueryPost::query()->whereIn('user_id', RelationQueryUser::query()->select('id')->where('name', 'ann'))->delete();
        $this->assertSame(4, $this->rows('dpr_rel_posts'));
    }

    public function testAQueryIsFreedAsSoonAsItIsNotUsed(): void
    {
        $queries = [
            'relation' => fn() => RelationQueryUser::query()->present('staff', fn($query) => $query->present('posts')),
            'nested relation' => fn() => RelationQueryUser::query()->absent('posts.comments'),
            'exists' => fn() => RelationQueryUser::query()->whereExists(RelationQueryPost::query()),
            'union' => fn() => RelationQueryUser::query()->present('posts')->union(RelationQueryUser::query()),
            'in' => fn() => RelationQueryUser::query()->whereIn('id', RelationQueryPost::query()->select('user_id')),
        ];
        gc_disable();

        try {
            foreach ($queries as $case => $build) {
                $query = $build();
                $query->get();
                $reference = \WeakReference::create($query);
                unset($query);

                $this->assertNull($reference->get(), $case);
            }
        } finally {
            gc_enable();
        }
    }

    public function testUnclearSubqueriesAreRefused(): void
    {
        $calls = [
            'every column' => fn() => RelationQueryUser::query()->whereIn('id', RelationQueryPost::query()),
            'two columns' => fn() => RelationQueryUser::query()->whereIn('id', RelationQueryPost::query()->select('id', 'user_id')),
            'unsafe column' => fn() => RelationQueryUser::query()->whereColumn('id', 'id) OR (1=1'),
            'unsafe operator' => fn() => RelationQueryUser::query()->whereColumn('id', '= 1 OR', 'id'),
            'missing column' => fn() => RelationQueryUser::query()->whereColumn('id'),
        ];

        foreach ($calls as $case => $call) {
            try {
                $call();
                $this->fail("{$case} was accepted");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testManyParentsAreLoadedInSeveralQueries(): void
    {
        $values = implode(',', array_fill(0, 5200, "('bulk')"));
        $this->pdo->exec("INSERT INTO dpr_rel_users (name) VALUES {$values}");
        $last = (int) $this->pdo->query('SELECT MAX(id) FROM dpr_rel_users')->fetchColumn();
        $this->pdo->exec("INSERT INTO dpr_rel_posts (user_id, title) VALUES ({$last}, 'last')");

        $users = RelationQueryUser::query()->embed('posts')->embedCount('posts')->embedMax('posts', 'title')->orderBy('id')->get()->all();

        $this->assertSame(['last'], $this->column(end($users)->posts, 'title'));
        $this->assertSame(1, end($users)->posts_count);
        $this->assertSame('last', end($users)->posts_max_title);
        $this->assertSame(3, $users[0]->posts_count);
    }

    public function testRelationsFollowTheConnectionOfTheirParent(): void
    {
        $tenant = new \PDO('sqlite::memory:');
        $tenant->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $tenant->exec('CREATE TABLE dpr_rel_users (id INTEGER PRIMARY KEY, name TEXT, team TEXT, boss_id INTEGER)');
        $tenant->exec('CREATE TABLE dpr_rel_posts (id INTEGER PRIMARY KEY, user_id INTEGER, title TEXT)');
        $tenant->exec("INSERT INTO dpr_rel_users (id, name) VALUES (1, 'tenant')");
        $tenant->exec("INSERT INTO dpr_rel_posts (user_id, title) VALUES (1, 'tenant post')");

        $connections = new \ReflectionProperty(Database::class, 'connections');
        $connections->setValue(null, $connections->getValue() + ['tenant' => $tenant]);

        $this->assertSame(['tenant post'], $this->column(RelationQueryUser::query('tenant')->embed('posts')->find(1)->posts, 'title'));
        $this->assertSame(['tenant post'], $this->column(RelationQueryUser::query('tenant')->find(1)->posts, 'title'));
        $this->assertSame('p1', RelationQueryUser::find(1)->posts->first()->title);
    }

    public function testFindKeepsTheQueryAndItsConditions(): void
    {
        $query = RelationQueryUser::query();
        $query->find(1);

        $this->assertSame('bob', $query->find(2)->name);
        $this->assertSame('dee', RelationQueryUser::query()->where('team', 'p1')->orWhere('team', 'x')->find(4)->name);
        $this->assertNull(RelationQueryUser::query()->where('team', 'p1')->orWhere('team', 'x')->find(3));
        $this->assertSame(4, RelationQueryUser::query()->where('team', 'p1')->orWhere('team', 'x')->firstOrCreate(['name' => 'dee'])->id);
    }

    public function testPurgeStaysInsideTheQuery(): void
    {
        $this->assertSame(0, RelationQueryUser::query()->purge());
        $this->assertSame(0, RelationQueryUser::find(1)->posts()->purge(4));
        $this->assertSame(2, RelationQueryUser::find(1)->posts()->purge([1, 2, 5]));
        $this->assertSame(5, $this->rows('dpr_rel_posts'));
        $this->assertSame(1, RelationQueryTag::query()->purge(1, 3));
        $this->assertSame(3, $this->rows('dpr_rel_tags'));
    }

    public function testWritesWithHooksHonourTheLimitAndJoins(): void
    {
        RelationQueryPost::query()->orderBy('id', 'DESC')->limit(2)->withHooks()->delete();
        $this->assertSame(5, $this->rows('dpr_rel_posts'));

        RelationQueryUser::query()
            ->join('dpr_rel_posts', 'dpr_rel_posts.user_id', '=', 'dpr_rel_users.id')
            ->where('dpr_rel_posts.title', 'p4')
            ->withHooks()
            ->delete();
        $this->assertSame(['ann', 'cid', 'dee'], $this->column(RelationQueryUser::query()->orderBy('id')->get(), 'name'));
    }

    public function testChunksVisitEveryRowOnce(): void
    {
        $seen = [];
        $collect = function ($models) use (&$seen) {
            $this->assertLessThan(10, count($seen));
            array_push($seen, ...$this->column($models, 'name'));
        };

        RelationQueryUser::query()->where('team', 'x')->orWhere('team', 'p5')->chunkById(1, $collect);
        $this->assertSame(['bob', 'cid', 'dee'], $seen);

        $seen = [];
        RelationQueryUser::query()->select('name')->chunkById(2, $collect);
        $this->assertSame(['ann', 'bob', 'cid', 'dee'], $seen);

        $seen = [];
        RelationQueryUser::query()->orderBy('team')->chunk(1, $collect);
        sort($seen);
        $this->assertSame(['ann', 'bob', 'cid', 'dee'], $seen);
    }

    public function testPivotWritesBindEveryTypeAndAreAllOrNothing(): void
    {
        $user = RelationQueryUser::find(4);

        $this->assertSame(1, $user->tags()->link(1, ['active' => false]));
        $this->assertSame(0, $user->tags()->link([]));
        $this->assertSame(0, $user->tags()->unlink([]));
        $this->assertSame(1, $user->tags()->unlink(1));

        try {
            RelationQueryUser::find(1)->tags()->relate([2 => ['missing_column' => 1], 1 => []]);
            $this->fail('An unknown pivot column must fail');
        } catch (\PDOException | \RuntimeException) {
            $this->assertCount(3, $this->pdo->query('SELECT id FROM dpr_rel_user_tag WHERE user_id = 1')->fetchAll());
        }
    }

    public function testIssetSeesAttributesAndRelations(): void
    {
        $user = RelationQueryUser::find(1);

        $this->assertTrue(isset($user->name));
        $this->assertFalse(empty($user->name));
        $this->assertFalse(isset($user->boss_id));
        $this->assertFalse(isset($user->missing));
        $this->assertTrue(isset($user->posts));

        unset($user->name);
        $this->assertNull($user->name);
    }

    public function testReadingAMethodNameOfTheModelDoesNotCallIt(): void
    {
        $user = RelationQueryUser::find(4);

        $this->assertNull($user->delete);
        $this->assertNull($user->save);
        $this->assertSame('DEE', $user->shout);
        $this->assertSame(4, $this->rows('dpr_rel_users'));
    }

    public function testLoadAndFreshWorkOnAModel(): void
    {
        $user = RelationQueryUser::find(3);

        $this->assertSame($user, $user->load(['posts.comments', 'tags']));
        $this->assertTrue($user->relationLoaded('posts'));
        $this->assertTrue($user->relationLoaded('tags'));

        $user->name = 'changed';
        $this->assertSame('cid', $user->fresh()->name);
        $this->assertTrue($user->fresh('posts')->relationLoaded('posts'));

        $user->delete();
        $this->assertNull($user->fresh());
    }

    public function testWrittenValuesAreKeptInMemory(): void
    {
        $post = RelationQueryPost::create(['user_id' => 1, 'title' => 'new']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $post->created_at);
        $this->assertSame([], $post->getDirtyAttributes());

        $post = RelationQueryPost::find(1);
        $post->increment('views', 1, ['title' => 'seen']);
        $this->assertSame([], $post->getDirtyAttributes());

        $this->pdo->exec('UPDATE dpr_rel_posts SET views = views + 10 WHERE id = 1');
        $post->live = 0;
        $post->save();

        $this->assertNotNull($post->updated_at);
        $this->assertEquals(11, RelationQueryPost::find(1)->views);
        $this->assertSame('seen', RelationQueryPost::find(1)->title);
    }

    public function testDirtyAttributesCompareArraysDatesAndBooleans(): void
    {
        $user = RelationQueryUser::find(1);
        $user->setOriginalAttributes(['team' => ['a'], 'boss_id' => '0', 'name' => new \DateTimeImmutable('2025-01-01')] + $user->getAttributes());

        $user->team = ['a'];
        $user->boss_id = false;
        $user->name = new \DateTimeImmutable('2025-01-01');
        $this->assertSame([], $user->getDirtyAttributes());

        $user->team = ['b'];
        $this->assertSame(['team'], array_keys($user->getDirtyAttributes()));
    }

    public function testAModelWithoutAnIdColumnCanBeSaved(): void
    {
        $this->assertTrue((new RelationQueryPlain(['code' => 'a']))->save());
        $this->assertSame(1, $this->rows('dpr_rel_plain'));
    }

    public function testARowReadWithoutItsKeyIsNotInsertedAgain(): void
    {
        $user = RelationQueryUser::query()->select('name')->first();
        $this->assertTrue($user->save());

        $user->name = 'changed';

        try {
            $user->save();
            $this->fail('A row without its key cannot be saved');
        } catch (\LogicException) {
            $this->assertSame(4, $this->rows('dpr_rel_users'));
        }

        $this->assertTrue(RelationQueryUser::find(1)->fork()->save());
        $this->assertSame(5, $this->rows('dpr_rel_users'));
    }

    public function testAssociateForgetsTheParentLoadedBefore(): void
    {
        $post = RelationQueryPost::query()->embed(['user', 'comments'])->find(1);

        $post->user()->associate(2);
        $this->assertSame('bob', $post->user->name);
        $this->assertTrue($post->relationLoaded('comments'));

        $post->user()->dissociate();
        $this->assertNull($post->user);
    }

    public function testAFailedCommitDoesNotLeaveATransactionOpen(): void
    {
        $database = new Database('default');

        try {
            $database->transaction(function () {
                $this->pdo->rollBack();
            });
            $this->fail('Committing a transaction that is gone must fail');
        } catch (\PDOException) {
            $this->assertSame(0, Database::transactionLevel('default'));
        }

        $this->assertSame('done', $database->transaction(fn() => 'done'));
    }

    public function testJsonConditionsMatchTheSameRowsOnEveryDatabase(): void
    {
        $this->pdo->exec("UPDATE dpr_rel_users SET team = '{\"tags\":[\"php\",\"go\"],\"n\":5,\"ok\":true,\"o\":{\"k\":\"v\"}}' WHERE id = 1");
        $this->pdo->exec("UPDATE dpr_rel_users SET team = '{\"tags\":[\"js\"],\"n\":6,\"ok\":false,\"o\":{\"k\":\"w\"}}' WHERE id = 2");
        $this->pdo->exec('DELETE FROM dpr_rel_users WHERE id > 2');

        $matches = fn($path, $value) => $this->column(RelationQueryUser::query()->whereJson('team', $path, $value)->orderBy('id')->get(), 'name');

        $this->assertSame(['ann'], $matches('$.tags', 'php'));
        $this->assertSame(['ann'], $matches('$.tags', ['go', 'php']));
        $this->assertSame([], $matches('$.tags', ['php', 'js']));
        $this->assertSame(['ann'], $matches('o.k', 'v'));
        $this->assertSame(['ann'], $matches('$.o', ['k' => 'v']));
        $this->assertSame(['bob'], $matches('$.n', 6));
        $this->assertSame([], $matches('$.n', '6'));
        $this->assertSame(['ann'], $matches('$.ok', true));
        $this->assertSame(['bob'], $matches('$.ok', false));
        $this->assertSame([], $matches('$.missing', 'x'));
    }

    public function testHelperQueriesKeepTheirMeaning(): void
    {
        $this->assertSame(0, RelationQueryUser::query()->search(['name'], '0')->count());
        $this->assertSame(1, RelationQueryUser::query()->search(['name', 'posts.title'], 'p4')->count());
        $this->assertEquals(2.33, (float) RelationQueryPost::query()->where('id', 7)->toRatio('id', 'user_id')->first()->ratio);
        $this->assertEquals(2, RelationQueryUser::query()->transformBy(
            fn($query) => $query->selectRaw('COUNT(*)')->where('team', 'x'),
            'total'
        )->first()->total);
        $this->assertNull(RelationQueryPost::query()->withAge('updated_at')->first()->age);
    }
}
