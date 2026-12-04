<?php

namespace Tests\Unit\Builder;

use PDO;
use Phaseolies\Config\Config;
use Phaseolies\Database\Database;
use Phaseolies\DI\Container;
use PHPUnit\Framework\TestCase;
use Tests\Support\MockContainer;

/**
 * getConnection() and view() use the connection chosen with connection(),
 * like every other Database method. They used to be static and always ran
 * on the default connection.
 */
class DatabaseConnectionScopeTest extends TestCase
{
    private PDO $primary;
    private PDO $second;

    /**
     * @var array<string, mixed>
     */
    private array $configState = [];

    protected function setUp(): void
    {
        $config = new \ReflectionClass(Config::class);
        foreach (['config' => [], 'cacheFile' => null, 'loadedFromCache' => false, 'fileHashes' => []] as $name => $value) {
            if ($config->hasProperty($name)) {
                $this->configState[$name] = $config->getProperty($name)->getValue();
                $config->getProperty($name)->setValue(null, $value);
            }
        }

        Container::setInstance(new MockContainer());
        Config::set('database.default', 'primary');

        $this->primary = $this->connection('primary');
        $this->second = $this->connection('second');

        $this->setDatabaseStatics(['primary' => $this->primary, 'second' => $this->second]);
    }

    protected function tearDown(): void
    {
        $this->setDatabaseStatics([]);

        $config = new \ReflectionClass(Config::class);
        foreach ($this->configState as $name => $value) {
            $config->getProperty($name)->setValue(null, $value);
        }

        Container::forgetInstance();
    }

    private function connection(string $label): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, team TEXT)');
        $pdo->exec("INSERT INTO users (name, team) VALUES ('{$label}-ann', 'red'), ('{$label}-bob', 'blue')");
        $pdo->exec('CREATE VIEW user_view AS SELECT id, name, team FROM users');

        return $pdo;
    }

    /**
     * @param array<string, PDO> $connections
     */
    private function setDatabaseStatics(array $connections): void
    {
        foreach (['connections' => $connections, 'transactions' => [], 'drivers' => []] as $property => $value) {
            (new \ReflectionProperty(Database::class, $property))->setValue(null, $value);
        }
    }

    public function testGetConnectionReturnsTheChosenConnection(): void
    {
        $database = new Database();

        $this->assertSame($this->second, $database->connection('second')->getConnection());
        $this->assertSame($this->primary, $database->connection('primary')->getConnection());
    }

    public function testGetConnectionDefaultsToTheDefaultConnection(): void
    {
        $this->assertSame($this->primary, (new Database())->getConnection());
    }

    public function testViewReadsFromTheChosenConnection(): void
    {
        $rows = (new Database())->connection('second')->view('user_view');

        $this->assertSame(['second-ann', 'second-bob'], array_column($rows, 'name'));
    }

    public function testViewWithConditionsReadsFromTheChosenConnection(): void
    {
        $rows = (new Database())->connection('second')->view('user_view', ['team' => 'blue']);

        $this->assertSame(['second-bob'], array_column($rows, 'name'));
    }

    public function testViewDefaultsToTheDefaultConnection(): void
    {
        $this->assertSame(['primary-ann', 'primary-bob'], array_column((new Database())->view('user_view'), 'name'));
    }

    public function testViewRejectsAnInvalidName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new Database())->connection('second')->view('user_view; DROP TABLE users');
    }
}
