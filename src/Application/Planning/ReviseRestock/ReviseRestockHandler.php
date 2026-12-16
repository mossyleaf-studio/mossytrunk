<?php

declare(strict_types=1);

namespace App\Application\Planning\ReviseRestock;

use App\Application\Planning\PlanningCalendar;
use App\Application\Planning\TargetEvent;
use App\Application\Transaction;
use App\Domain\Planning\Exception\PastRestockTarget;
use App\Domain\Planning\Exception\RestockFromAnotherSupplier;
use App\Domain\Planning\Exception\RestockWithoutEvent;
use App\Domain\Planning\RestockRepository;
use App\Domain\Purchasing\SupplierRepository;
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
        if (!$restock->acceptsSupplier($supplier->id())) {
            throw new RestockFromAnotherSupplier($this->suppliers->get($restock->supplierId())->name());
        }
        $restock->revise($supplier->id(), $command->note, $event->id(), $command->leadDays);
        $day = $this->calendar->today();
        if ($restock->isPastOn($day->today, $day->daysOf($event))) {
            throw new PastRestockTarget();
        }
        $this->transaction->commit();
    }
}
