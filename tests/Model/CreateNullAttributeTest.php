<?php

namespace Tests\Unit\Model;

use PDO;
use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Model;
use Phaseolies\DI\Container;
use PHPUnit\Framework\TestCase;
use Tests\Support\MockContainer;

class CreateNullAttributeUser extends Model
{
    protected $table = 'users';
    protected $connection = 'default';
    protected $timeStamps = false;
    protected $creatable = ['name', 'status', 'nickname'];
}

class CreateNullAttributeKeyedUser extends Model
{
    protected $table = 'users';
    protected $connection = 'default';
    protected $timeStamps = false;
    protected $creatable = ['id', 'name', 'status'];
}

/**
 * An attribute set to null is written as NULL on insert, instead of being
 * left out so the column default takes its place.
 */
class CreateNullAttributeTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->pdo->exec("CREATE TABLE users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT,
            status TEXT NULL DEFAULT 'active',
            nickname TEXT NULL DEFAULT 'guest'
        )");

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

    private function row(int $id): array
    {
        return $this->pdo->query("SELECT * FROM users WHERE id = {$id}")->fetch(PDO::FETCH_ASSOC);
    }

    public function testCreateStoresExplicitNull(): void
    {
        $user = CreateNullAttributeUser::create(['name' => 'Ann', 'status' => null]);

        $row = $this->row((int) $user->id);

        $this->assertNull($row['status']);
        $this->assertSame('guest', $row['nickname']);
    }

    public function testSaveStoresExplicitNull(): void
    {
        $user = new CreateNullAttributeUser();
        $user->name = 'Ann';
        $user->status = null;
        $user->nickname = null;
        $user->save();

        $row = $this->row((int) $user->id);

        $this->assertNull($row['status']);
        $this->assertNull($row['nickname']);
    }

    public function testUnsetAttributesKeepTheColumnDefault(): void
    {
        $user = CreateNullAttributeUser::create(['name' => 'Ann']);

        $row = $this->row((int) $user->id);

        $this->assertSame('active', $row['status']);
        $this->assertSame('guest', $row['nickname']);
    }

    public function testFirstOrCreateStoresExplicitNull(): void
    {
        $user = CreateNullAttributeUser::firstOrCreate(['name' => 'Ann'], ['status' => null]);

        $this->assertNull($this->row((int) $user->id)['status']);
    }

    public function testNullAttributeOutsideCreatableIsIgnored(): void
    {
        $user = new CreateNullAttributeUser();
        $user->name = 'Ann';
        $user->unknown = null;
        $user->save();

        $this->assertSame('Ann', $this->row((int) $user->id)['name']);
    }

    public function testNullPrimaryKeyIsLeftForTheDatabase(): void
    {
        $first = CreateNullAttributeKeyedUser::create(['id' => null, 'name' => 'Ann', 'status' => null]);
        $second = CreateNullAttributeKeyedUser::create(['id' => null, 'name' => 'Bob']);

        $this->assertSame(1, (int) $first->id);
        $this->assertSame(2, (int) $second->id);
        $this->assertNull($this->row(1)['status']);
        $this->assertSame('active', $this->row(2)['status']);
    }
}
