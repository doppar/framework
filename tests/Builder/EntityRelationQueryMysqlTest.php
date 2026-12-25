<?php

namespace Tests\Unit\Builder;

require_once __DIR__ . '/EntityRelationQueryBehavior.php';

use Phaseolies\Database\Database;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

final class OldServerPdo extends \PDO
{
    public string $version = '';

    public array $statements = [];

    public function getAttribute(int $attribute): mixed
    {
        return $attribute === \PDO::ATTR_SERVER_VERSION ? $this->version : parent::getAttribute($attribute);
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->statements[] = $query;

        return parent::prepare($query, $options);
    }
}

#[Group('database-external')]
#[Group('mysql')]
final class EntityRelationQueryMysqlTest extends EntityRelationQueryDriverTestCase
{
    protected static function driverName(): string
    {
        return 'mysql';
    }

    public static function serversWithoutWindowFunctions(): array
    {
        return [['5.7.44'], ['5.7.44-log'], ['5.5.5-10.1.48-MariaDB'], ['10.1.48-MariaDB']];
    }

    #[DataProvider('serversWithoutWindowFunctions')]
    public function testALimitPerParentWorksWithoutWindowFunctions(string $version): void
    {
        $pdo = $this->useServer($version);

        $this->testALimitAppliesToEachParent();
        $this->assertStringNotContainsString('ROW_NUMBER', implode("\n", $pdo->statements));
    }

    public function testManyParentsShareAFewStatementsWithoutWindowFunctions(): void
    {
        $this->pdo->exec('INSERT INTO dpr_rel_users (name) VALUES ' . implode(',', array_fill(0, 246, "('bulk')")));
        $this->pdo->exec("INSERT INTO dpr_rel_posts (user_id, title) SELECT id, 'only' FROM dpr_rel_users WHERE name = 'bulk'");
        $pdo = $this->useServer('5.7.44');

        $users = RelationQueryUser::query()->embed('newestPosts')->orderBy('id')->get()->all();

        $this->assertCount(250, $users);
        $this->assertSame('only', $users[249]->newestPosts->first()->title);
        $this->assertCount(2, $users[0]->newestPosts->all());
        $this->assertCount(3, array_filter($pdo->statements, fn($sql) => str_contains($sql, 'UNION ALL')));
    }

    public static function serversWithWindowFunctions(): array
    {
        return [['8.0.36'], ['8.4.13'], ['5.5.5-10.6.12-MariaDB'], ['11.4.2-MariaDB']];
    }

    #[DataProvider('serversWithWindowFunctions')]
    public function testNewerServersRankTheRowsInOneStatement(string $version): void
    {
        $query = RelationQueryUser::query();
        $pdo = $this->useServer($version);
        (new \ReflectionProperty($query, 'pdo'))->setValue($query, $pdo);

        $this->assertTrue((new \ReflectionMethod($query, 'supportsWindowFunctions'))->invoke($query));
    }

    private function useServer(string $version): OldServerPdo
    {
        [$dsn, $username, $password] = $this->mysqlConnectionConfig();

        $pdo = new OldServerPdo($dsn, $username, $password, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $pdo->version = $version;
        $this->setStaticProperty(Database::class, 'connections', ['default' => $pdo, 'mysql' => $pdo]);

        return $pdo;
    }
}
