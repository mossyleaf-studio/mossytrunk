<?php

declare(strict_types=1);

namespace App\Planning\Application\PlanRestock;

use App\Planning\Application\PlanningCalendar;
use App\Planning\Application\TargetEvent;
use App\Planning\Domain\Exception\PastRestockTarget;
use App\Planning\Domain\Exception\RestockWithoutEvent;
use App\Planning\Domain\Restock;
use App\Planning\Domain\RestockRepository;
use App\Purchasing\Domain\SupplierRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class PlanRestockHandler
{
    public function __construct(
        private RestockRepository $restocks,
        private SupplierRepository $suppliers,
        private TargetEvent $targetEvent,
        private PlanningCalendar $calendar,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(PlanRestock $command): Ulid
    {
        $supplier = $this->suppliers->get(Ulid::fromString($command->supplierId));
        $event = $this->targetEvent->of($command->eventId) ?? throw new RestockWithoutEvent();
        $restock = Restock::plan($supplier->workspace(), $supplier->id(), $command->note, $event->id(), $command->leadDays);
        $day = $this->calendar->today();
        if ($restock->isPastOn($day->today, $day->daysOf($event))) {
            throw new PastRestockTarget();
        }
        $this->restocks->add($restock);
        $this->transaction->saveChanges();

        return $restock->id();
    }
}
