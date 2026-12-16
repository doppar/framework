<?php

namespace Tests\Unit\Model\ReservedWords;

require_once __DIR__ . '/ReservedWordsBehavior.php';

use PHPUnit\Framework\Attributes\Group;

#[Group('database-external')]
#[Group('mysql')]
final class ReservedWordsMysqlTest extends ReservedWordsTest
{
    protected static function driverName(): string
    {
        return 'mysql';
    }
}
