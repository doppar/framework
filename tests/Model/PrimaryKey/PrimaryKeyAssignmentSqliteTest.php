<?php

namespace Tests\Unit\Model\PrimaryKey;

require_once __DIR__ . '/PrimaryKeyAssignmentBehavior.php';

final class PrimaryKeyAssignmentSqliteTest extends PrimaryKeyAssignmentTest
{
    protected static function driverName(): string
    {
        return 'sqlite';
    }
}
