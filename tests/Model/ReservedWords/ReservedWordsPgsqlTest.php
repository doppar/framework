<?php

namespace Tests\Unit\Model\ReservedWords;

require_once __DIR__ . '/ReservedWordsBehavior.php';

use PHPUnit\Framework\Attributes\Group;

#[Group('database-external')]
#[Group('pgsql')]
final class ReservedWordsPgsqlTest extends ReservedWordsTest
{
    protected static function driverName(): string
    {
        return 'pgsql';
    }
}
