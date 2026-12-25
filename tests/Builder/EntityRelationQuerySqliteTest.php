<?php

namespace Tests\Unit\Builder;

require_once __DIR__ . '/EntityRelationQueryBehavior.php';

final class EntityRelationQuerySqliteTest extends EntityRelationQueryDriverTestCase
{
    protected static function driverName(): string
    {
        return 'sqlite';
    }
}
