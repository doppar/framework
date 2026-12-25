<?php

namespace Tests\Unit\Builder;

require_once __DIR__ . '/EntityRelationQueryBehavior.php';

use PHPUnit\Framework\Attributes\Group;

#[Group('database-external')]
#[Group('pgsql')]
final class EntityRelationQueryPgsqlTest extends EntityRelationQueryDriverTestCase
{
    protected static function driverName(): string
    {
        return 'pgsql';
    }
}
