<?php

namespace Tests\Unit\Model;

use Carbon\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Phaseolies\Database\Entity\Casts\CastManager;

final class CastEdgeCaseTest extends TestCase
{
    public function testACollectionCastIgnoresJsonThatIsNotAList(): void
    {
        $this->assertSame([], CastManager::get('collection', '5')->all());
        $this->assertSame([1, 2], CastManager::get('collection', '[1,2]')->all());
    }

    public function testADateCastLeavesTheGivenDateAlone(): void
    {
        $date = Carbon::parse('2025-01-01 10:00:00');

        $this->assertSame('2025-01-01 00:00:00', (string) CastManager::get('date', $date));
        $this->assertSame('2025-01-01 10:00:00', (string) $date);
    }

    public static function jsonCasts(): array
    {
        return [['array'], ['json'], ['object'], ['collection']];
    }

    #[DataProvider('jsonCasts')]
    public function testAValueThatCannotBeEncodedIsNotStoredAsFalse(string $cast): void
    {
        $this->expectException(\JsonException::class);

        CastManager::set($cast, ["\xff"]);
    }
}
