<?php

namespace Tests\Unit\Builder;

require_once __DIR__ . '/SharedBuilderBehavior.php';

use PHPUnit\Framework\Attributes\Group;

#[Group('database-external')]
#[Group('pgsql')]
final class SharedBuilderPgsqlTest extends SharedBuilderDriverTestCase
{
    protected static function driverName(): string
    {
        return 'pgsql';
    }
}
