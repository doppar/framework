<?php

namespace Tests\Unit\Model\ReservedWords;

require_once __DIR__ . '/ReservedWordsBehavior.php';

final class ReservedWordsSqliteTest extends ReservedWordsTest
{
    protected static function driverName(): string
    {
        return 'sqlite';
    }
}
