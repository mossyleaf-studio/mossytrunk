<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use App\Shared\Domain\BusinessTime;

final readonly class Agenda
{
    private const string WEEK_AHEAD = '+6 days';

    /**
     * @param list<AgendaEntry> $late
     * @param list<AgendaEntry> $thisWeek
     * @param list<AgendaEntry> $later
     * @param list<AgendaEntry> $waiting
     */
    private function __construct(
        public array $late,
        public array $thisWeek,
        public array $later,
        public array $waiting,
    ) {
    }

    /**
     * @param list<AgendaStep|AgendaCommission> $steps
     * @param list<AgendaRestock>               $restocks
     */
    public static function of(array $steps, array $restocks, \DateTimeImmutable $today): self
    {
        $todayDay = BusinessTime::day($today);
        $weekEnd = BusinessTime::day(BusinessTime::local($today)->modify(self::WEEK_AHEAD));
        $groups = ['late' => [], 'thisWeek' => [], 'later' => [], 'waiting' => []];
        foreach ($steps as $step) {
            $group = self::groupOf($step->state(), BusinessTime::day($step->start()), $weekEnd);
            if (null !== $group) {
                $groups[$group][] = $step;
            }
        }
        foreach ($restocks as $restock) {
            $group = self::restockGroupOf($restock->state(), BusinessTime::day($restock->start()), $todayDay, $weekEnd);
            if (null !== $group) {
                $groups[$group][] = $restock;
            }
        }

        return new self(
            self::sorted($groups['late']),
            self::sorted($groups['thisWeek']),
            self::sorted($groups['later']),
            self::sorted($groups['waiting']),
        );
    }

    /**
     * @param list<AgendaEntry> $entries
     *
     * @return list<AgendaEntry>
     */
    private static function sorted(array $entries): array
    {
        usort($entries, static fn (AgendaEntry $a, AgendaEntry $b): int => [BusinessTime::day($a->start()), BusinessTime::day($a->end())] <=> [BusinessTime::day($b->start()), BusinessTime::day($b->end())]);

        return $entries;
    }

    /**
     * @return 'late'|'thisWeek'|'later'|'waiting'|null
     */
    private static function groupOf(StepState $state, string $start, string $weekEnd): ?string
    {
        return match ($state) {
            StepState::Done => null,
            StepState::Late => 'late',
            StepState::Ongoing => 'thisWeek',
            StepState::Waiting => 'waiting',
            StepState::Upcoming => $start <= $weekEnd ? 'thisWeek' : 'later',
        };
    }

    /**
     * @return 'late'|'thisWeek'|'later'|'waiting'|null
     */
    private static function restockGroupOf(StepState $state, string $orderBy, string $today, string $weekEnd): ?string
    {
        return match (true) {
            StepState::Done !== $state => self::groupOf($state, $orderBy, $weekEnd),
            $orderBy < $today => null,
            default => self::groupOf(StepState::Upcoming, $orderBy, $weekEnd),
        };
    }
}
