<?php

namespace Tests\Unit\Builder;

require_once __DIR__ . '/RowLockBehavior.php';

use PHPUnit\Framework\Attributes\Group;

#[Group('database-external')]
#[Group('pgsql')]
final class RowLockPgsqlTest extends RowLockDriverTestCase
{
    protected static function driverName(): string
    {
        return 'pgsql';
    }
}
