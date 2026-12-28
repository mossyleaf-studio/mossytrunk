<?php

declare(strict_types=1);

namespace App\Planning\Application\GetPlanning;

use App\Planning\Application\ReleaseView;
use App\Planning\Application\RestockView;

/**
 * @phpstan-type StepItem array{kind: 'step', label: string, days: int|float, perDesign: bool, waiting: bool, duration: int|float, done: bool, start: string, end: string, state: string, release: array{id: string, day: string}, owner: array{kind: string, id: string, name: string}}
 * @phpstan-type EventItem array{id: string, name: string, start: string, end: string, readyBy: string, readyDaysBefore: int, status: string, approximate: bool}
 * @phpstan-type CommissionItem array{kind: 'commission', id: string, title: string, customer: string, plannedDays: int|float, start: string, end: string, deliveryDay: ?string, afterDelivery: bool, done: bool, state: string}
 * @phpstan-type OverdueItem array{kind: string, id: string, name: string, detail: ?string, event: ?string, ownerId: ?string, daysLate: int, eventStatus: ?string, steps: list<array{label: string, daysLate: int}>}
 * @phpstan-type RestockItem array{kind: 'restock', id: string, supplier: array{id: string, name: string}, note: ?string, day: string, event: array{id: string, name: string, start: string, end: string, status: string, approximate: bool}, readyBy: string, leadDays: int, orderBy: string, ordered: bool, orderedOn: ?string, supplierOrder: array{id: string, reference: string}|null, state: string, past: bool}
 */
final readonly class PlanningView
{
    /**
     * @param list<EventItem>                           $events
     * @param list<StepItem|RestockItem|CommissionItem> $late
     * @param list<StepItem|RestockItem|CommissionItem> $thisWeek
     * @param list<StepItem|RestockItem|CommissionItem> $later
     * @param list<StepItem|RestockItem|CommissionItem> $waiting
     * @param list<ReleaseView>                         $releases
     * @param list<RestockView>                         $restocks
     * @param list<CommissionItem>                      $commissions
     * @param list<OverdueItem>                         $overdue
     */
    public function __construct(
        public string $today,
        public array $events,
        public array $late,
        public array $thisWeek,
        public array $later,
        public array $waiting,
        public array $releases,
        public array $restocks,
        public array $commissions,
        public array $overdue,
    ) {
    }
}
