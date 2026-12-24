<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning\Domain;

use App\Planning\Domain\Lateness;
use App\Shared\Domain\BusinessTime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LatenessTest extends TestCase
{
    #[DataProvider('moments')]
    public function testLatenessIsCountedInParisDays(string $due, string $now, int $days, bool $alarming): void
    {
        $late = Lateness::days(BusinessTime::at($due), new \DateTimeImmutable($now));

        self::assertSame([$days, $alarming], [$late, Lateness::alarming($late)]);
    }

    /**
     * @return iterable<string, array{string, string, int, bool}>
     */
    public static function moments(): iterable
    {
        yield 'three days' => ['2026-07-01', '2026-07-04 12:00:00 UTC', 3, false];
        yield 'four days' => ['2026-07-01', '2026-07-05 12:00:00 UTC', 4, true];
        yield 'already the fourth day in Paris' => ['2026-07-01', '2026-07-04 22:30:00 UTC', 4, true];
        yield 'still the third day in Paris' => ['2026-07-01', '2026-07-04 21:30:00 UTC', 3, false];
        yield 'over the spring change' => ['2026-03-27', '2026-03-30 22:30:00 UTC', 4, true];
        yield 'over the autumn change' => ['2026-10-23', '2026-10-26 22:30:00 UTC', 3, false];
        yield 'not late' => ['2026-07-05', '2026-07-01 12:00:00 UTC', -4, false];
    }
}
