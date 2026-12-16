<?php

namespace Tests\Unit\Model\PrimaryKey;

use Phaseolies\Database\Entity\Attributes\Hook;
use Phaseolies\Database\Entity\Attributes\SoftDeletes;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Entity\Relations\LinkMany;
use Tests\Support\Database\ModelQueryDriverTestCase;

/**
 * A primary key passed in from outside must never make a model write to a
 * row other than the one it was read from.
 */
abstract class PrimaryKeyAssignmentTest extends ModelQueryDriverTestCase
{
    protected function tableDefinitions(): array
    {
        return [
            'teams' => [
                ['name' => 'id', 'type' => 'id'],
                ['name' => 'name', 'type' => 'string'],
            ],
            'players' => [
                ['name' => 'id', 'type' => 'id'],
                ['name' => 'team_id', 'type' => 'integer', 'nullable' => true],
                ['name' => 'name', 'type' => 'string'],
                ['name' => 'goals', 'type' => 'integer', 'default' => 0],
                ['name' => 'deleted_at', 'type' => 'datetime', 'nullable' => true],
            ],
        ];
    }

    protected function seedData(): array
    {
        return [
            'teams' => [['name' => 'Reds'], ['name' => 'Blues']],
            'players' => [
                ['team_id' => 1, 'name' => 'Ann'],
                ['team_id' => 2, 'name' => 'Ben'],
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function names(): array
    {
        return $this->pdo->query('SELECT id, name FROM players ORDER BY id')->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    public function testFillIgnoresThePrimaryKey(): void
    {
        $player = Player::find(1);
        $player->fill(['id' => 2, 'name' => 'Changed']);

        $this->assertEquals(1, $player->id);
        $this->assertTrue($player->save());
        $this->assertSame([1 => 'Changed', 2 => 'Ben'], $this->names());
    }

    public function testCreateInsertsANewRow(): void
    {
        $player = Player::create(['id' => 2, 'name' => 'Cid']);

        $this->assertEquals(3, $player->id);
        $this->assertSame([1 => 'Ann', 2 => 'Ben', 3 => 'Cid'], $this->names());

        Player::query()->create(['id' => 1, 'name' => 'Dan']);

        $this->assertSame([1 => 'Ann', 2 => 'Ben', 3 => 'Cid', 4 => 'Dan'], $this->names());
    }

    public function testCreateThroughARelationInsertsANewRow(): void
    {
        Team::find(1)->players()->create(['id' => 2, 'name' => 'Cid']);

        $this->assertSame([1 => 'Ann', 2 => 'Ben', 3 => 'Cid'], $this->names());
    }

    public function testConstructorAttributesNeverUpdateARow(): void
    {
        $player = new Player(['id' => 2, 'name' => 'Cid']);
        $player->goals = 4;

        $this->assertTrue($player->save());
        $this->assertEquals(3, $player->id);
        $this->assertSame([1 => 'Ann', 2 => 'Ben', 3 => 'Cid'], $this->names());
    }

    public function testUpdateOrCreateWritesTheMatchedRow(): void
    {
        Player::updateOrCreate(['name' => 'Ann'], ['id' => 2, 'goals' => 9]);
        Player::query()->updateOrCreate(['name' => 'Ann'], ['id' => 2, 'goals' => 9]);
        Player::updateOrIgnore(['name' => 'Ann'], ['id' => 2, 'goals' => 9]);

        $this->assertEquals([9, 0], [Player::find(1)->goals, Player::find(2)->goals]);
    }

    public function testUpdateOrCreateInsertsWhenTheKeyDoesNotExist(): void
    {
        Player::updateOrCreate(['id' => 99], ['name' => 'Cid']);

        $this->assertContains('Cid', $this->names());
    }

    public function testAKeyGeneratedByAHookIsInserted(): void
    {
        $player = GeneratedKeyPlayer::create(['id' => 2, 'name' => 'Cid']);
        $player->name = 'Dan';
        $player->save();

        $this->assertEquals(70, $player->id);
        $this->assertSame([1 => 'Ann', 2 => 'Ben', 70 => 'Dan'], $this->names());
    }

    public function testACreatableKeyIsInserted(): void
    {
        $player = KeyedPlayer::create(['id' => 50, 'name' => 'Cid']);

        $this->assertEquals(50, $player->id);
        $this->assertSame([1 => 'Ann', 2 => 'Ben', 50 => 'Cid'], $this->names());

        $player->name = 'Dan';
        $player->save();

        $this->assertSame([1 => 'Ann', 2 => 'Ben', 50 => 'Dan'], $this->names());
    }

    public function testACreatableKeyCannotReplaceAnExistingRow(): void
    {
        try {
            KeyedPlayer::create(['id' => 2, 'name' => 'Cid']);
            $this->fail('A duplicate key was accepted.');
        } catch (\PDOException) {
            $this->assertSame([1 => 'Ann', 2 => 'Ben'], $this->names());
        }
    }

    public function testACreatableKeyCanBeChanged(): void
    {
        $player = KeyedPlayer::find(1);
        $player->fill(['id' => 60]);
        $player->save();
        $player->update(['id' => 61, 'name' => 'Moved']);

        $this->assertSame([2 => 'Ben', 61 => 'Moved'], $this->names());
    }

    public function testAnAssignedKeyDoesNotRedirectWrites(): void
    {
        $player = Player::find(1);
        $player->id = 2;
        $player->name = 'Changed';
        $player->save();
        $player->name = 'Again';
        $player->save();

        $this->assertEquals(1, $player->id);

        $player->id = 2;
        $player->update(['name' => 'Updated']);

        $player->id = 2;
        $player->increment('goals');

        $this->assertSame([1 => 'Updated', 2 => 'Ben'], $this->names());
        $this->assertEquals(0, Player::find(2)->goals);

        $player->id = 2;
        $player->delete();

        $this->assertSame([2 => 'Ben'], $this->names());
    }

    public function testSoftDeleteStaysOnTheLoadedRow(): void
    {
        $player = SoftPlayer::find(1);
        $player->id = 2;
        $player->delete();

        $this->assertNull(SoftPlayer::find(1));
        $this->assertNotNull(SoftPlayer::find(2));

        $player->restore();

        $this->assertNotNull(SoftPlayer::find(1));
    }

    public function testEveryWayOfLoadingAModelUpdatesItsRow(): void
    {
        $loaded = [
            Player::query()->where('id', 1)->first(),
            Player::query()->where('id', 1)->get()->first(),
            Player::all()->first(),
            Player::find([1])->first(),
            Team::find(1)->players()->first(),
            Team::query()->embed('players')->where('id', 1)->first()->players->first(),
            unserialize(serialize(Player::find(1))),
        ];

        foreach ($loaded as $index => $player) {
            $player->name = "Name {$index}";
            $player->save();

            $this->assertSame([1 => "Name {$index}", 2 => 'Ben'], $this->names());
        }
    }
}

class Team extends Model
{
    protected $table = 'teams';
    protected $connection = 'default';
    protected $timeStamps = false;
    protected $creatable = ['name'];

    public function players(): LinkMany
    {
        return $this->linkMany(Player::class, 'team_id', 'id');
    }
}

class Player extends Model
{
    protected $table = 'players';
    protected $connection = 'default';
    protected $timeStamps = false;
    protected $creatable = ['team_id', 'name', 'goals'];
}

class KeyedPlayer extends Player
{
    protected $creatable = ['id', 'team_id', 'name', 'goals'];
}

class GeneratedKeyPlayer extends Player
{
    #[Hook('before_created')]
    public function generateKey(): void
    {
        $this->id = 70;
    }
}

#[SoftDeletes]
class SoftPlayer extends Player
{
}
