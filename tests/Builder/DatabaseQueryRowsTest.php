<?php

namespace Tests\Unit\Builder;

use PDO;
use Phaseolies\Config\Config;
use Phaseolies\Database\Database;
use Phaseolies\DI\Container;
use Phaseolies\Support\Collection;
use PHPUnit\Framework\TestCase;
use Tests\Support\MockContainer;

/**
 * query() returns a collection of rows, whatever the number of rows.
 *
 * It used to return the row itself when exactly one row matched, so code
 * that looped over the result walked the columns of that row instead.
 */
class DatabaseQueryRowsTest extends TestCase
{
    private PDO $pdo;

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
        Config::set('database.default', 'default');

        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT)');
        $this->pdo->exec("INSERT INTO users (id, name) VALUES (1, 'ann'), (2, 'bob'), (3, 'cid')");

        $this->setDatabaseStatics(['default' => $this->pdo]);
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

    /**
     * @param array<string, PDO> $connections
     */
    private function setDatabaseStatics(array $connections): void
    {
        foreach (['connections' => $connections, 'transactions' => [], 'drivers' => []] as $property => $value) {
            (new \ReflectionProperty(Database::class, $property))->setValue(null, $value);
        }
    }

    private function query(string $sql, array $params = []): Collection
    {
        return (new Database())->query($sql, $params);
    }

    public function testManyRows(): void
    {
        $rows = $this->query('SELECT id, name FROM users ORDER BY id');

        $this->assertCount(3, $rows);
        $this->assertSame(['ann', 'bob', 'cid'], array_column($rows->all(), 'name'));
    }

    public function testOneRowIsStillAList(): void
    {
        $rows = $this->query('SELECT id, name FROM users WHERE id = ?', [2]);

        $this->assertCount(1, $rows);
        $this->assertSame(['id' => 2, 'name' => 'bob'], $rows->first());
    }

    public function testNoRowsIsAnEmptyList(): void
    {
        $rows = $this->query('SELECT id, name FROM users WHERE id = ?', [99]);

        $this->assertCount(0, $rows);
        $this->assertNull($rows->first());
    }

    public function testMappingOneRowMapsTheRowNotItsColumns(): void
    {
        $names = $this->query('SELECT id, name FROM users WHERE id = ?', [1])
            ->map(fn(array $row) => $row['name'])
            ->all();

        $this->assertSame(['ann'], $names);
    }

    public function testShapeDoesNotDependOnTheRowCount(): void
    {
        foreach ([[1], [1, 2], [1, 2, 3]] as $ids) {
            $placeholders = implode(', ', array_fill(0, count($ids), '?'));
            $rows = $this->query("SELECT id FROM users WHERE id IN ({$placeholders}) ORDER BY id", $ids);

            $this->assertSame($ids, array_column($rows->all(), 'id'));
        }
    }
}
