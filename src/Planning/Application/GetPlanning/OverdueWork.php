<?php

declare(strict_types=1);

namespace App\Planning\Application\GetPlanning;

use App\Planning\Application\ReleaseView;
use App\Planning\Application\RestockView;
use App\Planning\Domain\Lateness;
use App\Planning\Domain\StepState;
use App\Shared\Domain\BusinessTime;

/**
 * @phpstan-import-type OverdueItem from PlanningView
 */
final class OverdueWork
{
    /**
     * @param list<ReleaseView> $releases
     * @param list<RestockView> $restocks
     *
     * @return list<OverdueItem>
     */
    public static function of(array $releases, Commissions $commissions, array $restocks, \DateTimeImmutable $today): array
    {
        return [
            ...self::releases($releases, $today),
            ...self::commissions($commissions, $today),
            ...self::restocks($restocks, $today),
        ];
    }

    /**
     * @param list<ReleaseView> $releases
     *
     * @return list<OverdueItem>
     */
    private static function releases(array $releases, \DateTimeImmutable $today): array
    {
        $items = [];
        foreach ($releases as $release) {
            $steps = [];
            foreach ($release->steps as $step) {
                if (StepState::Late->value === $step['state']) {
                    $steps[] = ['label' => $step['label'], 'daysLate' => Lateness::days(BusinessTime::at($step['end']), $today)];
                }
            }
            if ([] === $steps) {
                continue;
            }
            $daysLate = max(array_column($steps, 'daysLate'));
            if ($release->past || Lateness::alarming($daysLate)) {
                $items[] = ['kind' => $release->owner['kind'], 'id' => $release->id, 'name' => $release->owner['name'], 'detail' => null, 'event' => null, 'ownerId' => $release->owner['id'], 'daysLate' => $daysLate, 'eventStatus' => $release->event['status'] ?? null, 'steps' => $steps];
            }
        }

        return $items;
    }

    /**
     * @return list<OverdueItem>
     */
    private static function commissions(Commissions $commissions, \DateTimeImmutable $today): array
    {
        $items = [];
        foreach ($commissions->items as $commission) {
            $daysLate = Lateness::days(BusinessTime::at($commission['end']), $today);
            if (StepState::Late->value === $commission['state'] && Lateness::alarming($daysLate)) {
                $items[] = ['kind' => 'commission', 'id' => $commission['id'], 'name' => $commission['title'], 'detail' => $commission['customer'], 'event' => null, 'ownerId' => null, 'daysLate' => $daysLate, 'eventStatus' => null, 'steps' => []];
            }
        }

        return $items;
    }

    /**
     * @param list<RestockView> $restocks
     *
     * @return list<OverdueItem>
     */
    private static function restocks(array $restocks, \DateTimeImmutable $today): array
    {
        $items = [];
        foreach ($restocks as $restock) {
            $daysLate = Lateness::days(BusinessTime::at($restock->orderBy), $today);
            if (StepState::Late->value === $restock->state && Lateness::alarming($daysLate)) {
                $items[] = ['kind' => 'restock', 'id' => $restock->id, 'name' => $restock->supplier['name'], 'detail' => $restock->note, 'event' => $restock->event['name'], 'ownerId' => null, 'daysLate' => $daysLate, 'eventStatus' => $restock->event['status'], 'steps' => []];
            }
        }

        return $items;
    }
}
