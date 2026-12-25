<?php

namespace Tests\Unit\Model;

use PDO;
use PHPUnit\Framework\TestCase;
use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Hooks\HookHandler;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Temporal\Attributes\Temporal;
use Phaseolies\Database\Temporal\TemporalManager;
use Phaseolies\DI\Container;
use Phaseolies\Support\Contracts\Encryptable;
use Tests\Support\MockContainer;

#[Temporal]
class EncryptableAccount extends Model implements Encryptable
{
    protected $table = 'dpr_accounts';
    protected $connection = 'default';
    protected $timeStamps = false;
    protected $creatable = ['name', 'pin'];

    public function getEncryptedProperties(): array
    {
        return ['pin'];
    }
}

final class EncryptableModelTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $container = new MockContainer();
        Container::setInstance($container);
        $container->bind('db', fn() => new Database('default'));
        $container->bind('crypt', fn() => new class {
            public function encrypt(mixed $data): string
            {
                return 'enc:' . bin2hex(random_bytes(4)) . ':' . base64_encode((string) $data);
            }
        });

        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec('CREATE TABLE dpr_accounts (id INTEGER PRIMARY KEY, name TEXT, pin TEXT)');

        foreach (TemporalManager::createHistoryTableSql('dpr_accounts_history', 'sqlite') as $sql) {
            $this->pdo->exec($sql);
        }

        TemporalManager::resetCache();
        HookHandler::register(EncryptableAccount::class, [
            'after_created' => [self::class, 'snapshotCreated'],
            'after_updated' => [self::class, 'snapshotUpdated'],
        ]);
        $this->connections(['default' => $this->pdo]);
    }

    protected function tearDown(): void
    {
        unset(HookHandler::$hooks[EncryptableAccount::class]);
        TemporalManager::resetCache();
        $this->connections([]);
        Container::forgetInstance();
    }

    public static function snapshotCreated(Model $model): void
    {
        TemporalManager::snapshot($model, 'created');
    }

    public static function snapshotUpdated(Model $model): void
    {
        TemporalManager::snapshot($model, 'updated');
    }

    private function connections(array $connections): void
    {
        foreach (['connections' => $connections, 'transactions' => [], 'drivers' => []] as $name => $value) {
            (new \ReflectionProperty(Database::class, $name))->setValue(null, $value);
        }
    }

    private function pins(): array
    {
        return $this->pdo->query('SELECT pin FROM dpr_accounts ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    }

    public function testSavingAFetchedModelKeepsTheStoredValue(): void
    {
        $id = EncryptableAccount::create(['name' => 'ann', 'pin' => '0123'])->id;
        $account = EncryptableAccount::find($id);

        $this->assertStringStartsWith('enc:', $account->pin);

        $account->name = 'bob';
        $account->save();
        $this->assertSame(['0123'], $this->pins());

        $account->pin = '9999';
        $account->save();
        $this->assertSame(['9999'], $this->pins());
    }

    public function testCopiesOfAFetchedModelKeepTheStoredValue(): void
    {
        $id = EncryptableAccount::create(['name' => 'ann', 'pin' => '0123'])->id;

        EncryptableAccount::find($id)->fork()->save();
        EncryptableAccount::createFromModel(EncryptableAccount::query()->select('name', 'pin', 'id')->find($id)->fork());

        $this->assertSame(['0123', '0123', '0123'], $this->pins());
    }

    public function testColumnsThatWereNotSelectedAreNotAdded(): void
    {
        EncryptableAccount::create(['name' => 'ann', 'pin' => '0123']);

        $this->assertSame(['name' => 'ann'], EncryptableAccount::query()->select('name')->first()->getAttributes());
    }

    public function testHistoryStoresWhatTheTableStoresAndReadsItEncrypted(): void
    {
        $id = EncryptableAccount::create(['name' => 'ann', 'pin' => '0123'])->id;
        $account = EncryptableAccount::find($id);
        $account->name = 'bob';
        $account->save();

        foreach ($this->pdo->query('SELECT snapshot FROM dpr_accounts_history')->fetchAll(PDO::FETCH_COLUMN) as $snapshot) {
            $this->assertSame('0123', json_decode($snapshot, true)['pin']);
        }

        $this->assertStringStartsWith('enc:', EncryptableAccount::at('2999-01-01')->first()->pin);
        $this->assertStringStartsWith('enc:', $account->history()[0]->pin);
        $this->assertTrue($account->restoreTo('2999-01-01'));
        $this->assertSame(['0123'], $this->pins());
    }
}
