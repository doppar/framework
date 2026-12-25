<?php

namespace Tests\Unit\Builder;

require_once __DIR__ . '/SharedBuilderBehavior.php';

use PHPUnit\Framework\Attributes\Group;

#[Group('database-external')]
#[Group('mysql')]
final class SharedBuilderMysqlTest extends SharedBuilderDriverTestCase
{
    protected static function driverName(): string
    {
        return 'mysql';
    }
}
