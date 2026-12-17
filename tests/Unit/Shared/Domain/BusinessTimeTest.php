<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\BusinessTime;
use PHPUnit\Framework\TestCase;

final class BusinessTimeTest extends TestCase
{
    public function testAStoredDateKeepsItsCalendarDayWhateverZoneItWasLoadedIn(): void
    {
        foreach (['Asia/Tokyo', 'UTC', 'America/Los_Angeles'] as $zone) {
            $stored = new \DateTimeImmutable('2026-03-10', new \DateTimeZone($zone));

            self::assertSame('2026-03-10 00:00 Europe/Paris', BusinessTime::midnightOfDate($stored)->format('Y-m-d H:i e'));
        }
    }

    public function testAnInstantIsConvertedToItsParisDay(): void
    {
        $instant = new \DateTimeImmutable('2026-03-10', new \DateTimeZone('Asia/Tokyo'));

        self::assertSame('2026-03-09 00:00 Europe/Paris', BusinessTime::midnightOf($instant)->format('Y-m-d H:i e'));
    }
}
