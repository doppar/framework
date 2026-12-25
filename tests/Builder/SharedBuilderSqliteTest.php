<?php

namespace Tests\Unit\Builder;

require_once __DIR__ . '/SharedBuilderBehavior.php';

final class SharedBuilderSqliteTest extends SharedBuilderDriverTestCase
{
    protected static function driverName(): string
    {
        return 'sqlite';
    }
}
