<?php

declare(strict_types=1);

namespace App\Reporting\Application\Dashboard\GetDashboard;

use App\Event\Domain\Event;
use App\Reporting\Domain\SalesFigures;

final readonly class EventRanking
{
    /**
     * @param list<Event>                 $events
     * @param array<string, SalesFigures> $figures
     *
     * @return list<array{id: string, name: string, startDate: string, turnover: int, result: int}>
     */
    public static function of(int $year, array $events, array $figures): array
    {
        $rows = [];
        foreach ($events as $event) {
            if (!$event->period()->startsIn($year)) {
                continue;
            }
            $result = $figures[(string) $event->id()];
            $rows[] = [
                'id' => (string) $event->id(),
                'name' => $event->name(),
                'startDate' => $event->period()->start()->format('Y-m-d'),
                'turnover' => $result->turnover->amount(),
                'result' => $result->result->amount(),
            ];
        }
        usort($rows, static fn (array $a, array $b): int => $b['result'] <=> $a['result']);

        return $rows;
    }
}
