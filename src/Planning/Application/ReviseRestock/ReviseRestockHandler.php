<?php

declare(strict_types=1);

namespace App\Planning\Application\ReviseRestock;

use App\Planning\Application\PlanningCalendar;
use App\Planning\Application\TargetEvent;
use App\Planning\Domain\Exception\PastRestockTarget;
use App\Planning\Domain\Exception\RestockWithoutEvent;
use App\Planning\Domain\RestockRepository;
use App\Purchasing\Domain\SupplierRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class ReviseRestockHandler
{
    public function __construct(
        private RestockRepository $restocks,
        private SupplierRepository $suppliers,
        private TargetEvent $targetEvent,
        private PlanningCalendar $calendar,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(ReviseRestock $command): void
    {
        $restock = $this->restocks->get(Ulid::fromString($command->restockId));
        $supplier = $this->suppliers->get(Ulid::fromString($command->supplierId));
        $event = $this->targetEvent->of($command->eventId) ?? throw new RestockWithoutEvent();
        $restock->revise($supplier->id(), $command->note, $event->id(), $command->leadDays, $this->suppliers->get($restock->supplierId())->name());
        $day = $this->calendar->today();
        if ($restock->isPastOn($day->today, $day->daysOf($event))) {
            throw new PastRestockTarget();
        }
        $this->transaction->saveChanges();
    }
}
