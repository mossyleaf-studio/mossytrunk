<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Planning;

use App\Domain\Planning\Agenda;
use App\Domain\Planning\AgendaRestock;
use App\Domain\Planning\AgendaStep;
use App\Domain\Planning\ScheduledStep;
use App\Domain\Planning\StepState;
use App\Domain\Shared\BusinessTime;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class AgendaTest extends TestCase
{
    public function testEntriesAreGroupedByStateAndWeekThenSortedByDay(): void
    {
        $today = BusinessTime::at('2026-11-09 10:00');
        $late = self::step('late', '2026-11-05', '2026-11-06', $today);
        $soon = self::step('soon', '2026-11-12', '2026-11-13', $today);
        $earlier = self::step('earlier', '2026-11-10', '2026-11-10', $today);
        $far = self::step('far', '2026-11-20', '2026-11-21', $today);
        $done = self::step('done', '2026-11-12', '2026-11-12', $today, done: true);
        $waiting = self::step('waiting', '2026-11-08', '2026-11-12', $today, waiting: true);
        $restock = new AgendaRestock(new Ulid(), StepState::Upcoming, BusinessTime::at('2026-11-11'));

        $agenda = Agenda::of([$soon, $far, $done, $late, $waiting, $earlier], [$restock], $today);

        self::assertSame([$late], $agenda->late);
        self::assertSame([$earlier, $restock, $soon], $agenda->thisWeek);
        self::assertSame([$far], $agenda->later);
        self::assertSame([$waiting], $agenda->waiting);
    }

    public function testAnOrderedRestockStaysUntilItsOrderByDayPasses(): void
    {
        $today = BusinessTime::at('2026-11-09 10:00');
        $tickedAhead = new AgendaRestock(new Ulid(), StepState::Done, BusinessTime::at('2026-11-20'));
        $orderedToday = new AgendaRestock(new Ulid(), StepState::Done, BusinessTime::at('2026-11-09'));
        $orderedLate = new AgendaRestock(new Ulid(), StepState::Done, BusinessTime::at('2026-11-05'));

        $agenda = Agenda::of([], [$tickedAhead, $orderedLate, $orderedToday], $today);

        self::assertSame([$orderedToday], $agenda->thisWeek);
        self::assertSame([$tickedAhead], $agenda->later);
        self::assertSame([], $agenda->late);
    }

    private static function step(string $label, string $start, string $end, \DateTimeImmutable $today, bool $done = false, bool $waiting = false): AgendaStep
    {
        return AgendaStep::on(new Ulid(), new ScheduledStep($label, 1, false, $waiting, 1, $done, BusinessTime::at($start), BusinessTime::at($end)), $today);
    }
}
