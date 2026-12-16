<?php

namespace Tests\Unit\Model\PrimaryKey;

require_once __DIR__ . '/PrimaryKeyAssignmentBehavior.php';

use PHPUnit\Framework\Attributes\Group;

#[Group('database-external')]
#[Group('pgsql')]
final class PrimaryKeyAssignmentPgsqlTest extends PrimaryKeyAssignmentTest
{
    protected static function driverName(): string
    {
        return 'pgsql';
    }
}
