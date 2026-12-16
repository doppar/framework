<?php

namespace Tests\Unit\Builder;

use PDO;
use Phaseolies\Database\Database;
use Phaseolies\Database\Entity\Query\Builder;
use Phaseolies\Database\Migration\Blueprint;
use Phaseolies\Database\ReservedWords;
use Phaseolies\DI\Container;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\MockContainer;

/**
 * The schema builder quotes every name; the query builder quotes only the
 * reserved words, so the SQL of every other query stays as it was.
 */
#[AllowMockObjectsWithoutExpectations]
class IdentifierQuotingTest extends TestCase
{
    protected function tearDown(): void
    {
        Container::forgetInstance();

        parent::tearDown();
    }

    private function pdo(string $driver): PDO
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('getAttribute')->willReturn($driver);

        return $pdo;
    }

    private function schemaSql(string $driver, callable $callback, bool $creating = true): string
    {
        $db = $this->createMock(Database::class);
        $db->method('getConnection')->willReturn($this->pdo($driver));

        $container = new MockContainer();
        Container::setInstance($container);
        $container->bind('db', fn() => $db);

        $blueprint = new Blueprint('mails', $driver, $creating);
        $callback($blueprint);

        return $blueprint->toSql();
    }

    public function testMysqlAfterClauseIsQuoted(): void
    {
        $sql = $this->schemaSql('mysql', fn(Blueprint $table) => $table->string('to')->after('from'), false);

        $this->assertSame('ALTER TABLE `mails` ADD COLUMN `to` VARCHAR(255) NOT NULL AFTER `from`;', $sql);
    }

    public function testForeignKeyNamesAreQuoted(): void
    {
        $sql = $this->schemaSql('pgsql', function (Blueprint $table) {
            $table->foreign('from')->references('user')->on('public.order');
        }, false);

        $this->assertSame(
            'ALTER TABLE "mails" ADD CONSTRAINT "fk_mails_from" '
            . 'FOREIGN KEY ("from") REFERENCES "public"."order" ("user");',
            $sql
        );
    }

    public function testPostgresKeepsFoldingColumnNamesToLowercase(): void
    {
        $sql = $this->schemaSql('pgsql', function (Blueprint $table) {
            $table->string('userName');
            $table->string('"exactName"');
        });

        $this->assertStringContainsString('"username" VARCHAR(255)', $sql);
        $this->assertStringContainsString('"exactName" VARCHAR(255)', $sql);
    }

    public function testAnAlreadyQuotedColumnIsNotQuotedTwice(): void
    {
        $this->assertStringContainsString(
            '(`from` VARCHAR(255) NOT NULL)',
            $this->schemaSql('mysql', fn(Blueprint $table) => $table->string('`from`'))
        );
    }

    public function testOrdinaryQueriesAreLeftAlone(): void
    {
        $sql = (new Builder($this->pdo('pgsql'), 'users as u'))
            ->select('u.userName', 'email as contact', 'u.*', 'null as missing', 'CURRENT_DATE as today')
            ->join('posts p', 'p.user_id', '=', 'u.id')
            ->where('u.createdAt', '>', 1)
            ->orderBy('u.id')
            ->toSql();

        $this->assertSame(
            'SELECT u.userName, email as contact, u.*, null as missing, CURRENT_DATE as today FROM users as u'
            . ' INNER JOIN posts p ON p.user_id = u.id WHERE u.createdAt > ? ORDER BY u.id ASC',
            $sql
        );
    }

    #[DataProvider('columns')]
    public function testQuoteColumn(string $driver, string $column, string $expected): void
    {
        $this->assertSame($expected, ReservedWords::quoteColumn($column, $driver));
    }

    public static function columns(): array
    {
        return [
            ['mysql', 'from', '`from`'],
            ['mysql', 'From', '`From`'],
            ['pgsql', 'From', '"from"'],
            ['mysql', 'rank', '`rank`'],
            ['sqlite', 'rank', 'rank'],
            ['pgsql', 'user', '"user"'],
            ['mysql', 'user', 'user'],
            ['mysql', 'mails.from', 'mails.`from`'],
            ['mysql', 'order.*', '`order`.*'],
            ['mysql', 'from as to', '`from` as `to`'],
            ['mysql', '*', '*'],
            ['mysql', '`from`', '`from`'],
            ['mysql', 'COUNT(*) as total', 'COUNT(*) as total'],
            ['mysql', 'DISTINCT name', 'DISTINCT name'],
            ['mysql', 'limit * 2', 'limit * 2'],
            ['mysql', '', ''],
            ['unknown', 'from', 'from'],
        ];
    }

    #[DataProvider('tables')]
    public function testQuoteTable(string $driver, string $table, string $expected): void
    {
        $this->assertSame($expected, ReservedWords::quoteTable($table, $driver));
    }

    public static function tables(): array
    {
        return [
            ['mysql', 'users', 'users'],
            ['mysql', 'groups', '`groups`'],
            ['pgsql', 'Order', '"Order"'],
            ['mysql', 'order AS o', '`order` AS o'],
            ['mysql', 'order o', '`order` o'],
            ['sqlite', 'main.order', 'main.`order`'],
            ['mysql', '`order`', '`order`'],
        ];
    }
}
