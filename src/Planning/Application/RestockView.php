<?php

declare(strict_types=1);

namespace App\Planning\Application;

use App\Event\Domain\Event;
use App\Planning\Application\GetPlanning\PlanningView;
use App\Planning\Domain\AgendaRestock;
use App\Planning\Domain\Restock;
use App\Purchasing\Domain\Supplier;
use App\Purchasing\Domain\SupplierOrder;
use App\Shared\Domain\BusinessTime;

/**
 * @phpstan-import-type RestockItem from PlanningView
 */
final readonly class RestockView
{
    /**
     * @param array{id: string, name: string}                                                                $supplier
     * @param array{id: string, name: string, start: string, end: string, status: string, approximate: bool} $event
     * @param array{id: string, reference: string}|null                                                      $supplierOrder
     */
    public function __construct(
        public string $id,
        public array $supplier,
        public ?string $note,
        public string $day,
        public array $event,
        public string $readyBy,
        public int $leadDays,
        public string $orderBy,
        public bool $ordered,
        public ?string $orderedOn,
        public ?array $supplierOrder,
        public string $state,
        public bool $past,
        private AgendaRestock $agenda,
    ) {
    }

    public function agenda(): AgendaRestock
    {
        return $this->agenda;
    }

    public static function of(Restock $restock, PlanningDay $day, Supplier $supplier, Event $event, ?SupplierOrder $order): self
    {
        $days = $day->daysOf($event);
        $orderedOn = $restock->orderedOn();

        return new self(
            (string) $restock->id(),
            ['id' => (string) $supplier->id(), 'name' => $supplier->name()],
            $restock->note(),
            BusinessTime::day($restock->targetDay($days)),
            EventRef::of($event),
            BusinessTime::day($restock->readyBy($days)),
            $restock->leadDays(),
            BusinessTime::day($restock->orderBy($days)),
            $restock->isOrdered(),
            null === $orderedOn ? null : BusinessTime::day($orderedOn),
            null === $order ? null : ['id' => (string) $order->id(), 'reference' => $order->reference()],
            $restock->stateOn($day->today, $days)->value,
            $restock->isPastOn($day->today, $days),
            $restock->onAgenda($day->today, $days),
        );
    }

    /**
     * @return RestockItem
     */
    public function item(): array
    {
        return [
            'kind' => 'restock',
            'id' => $this->id,
            'supplier' => $this->supplier,
            'note' => $this->note,
            'day' => $this->day,
            'event' => $this->event,
            'readyBy' => $this->readyBy,
            'leadDays' => $this->leadDays,
            'orderBy' => $this->orderBy,
            'ordered' => $this->ordered,
            'orderedOn' => $this->orderedOn,
            'supplierOrder' => $this->supplierOrder,
            'state' => $this->state,
            'past' => $this->past,
        ];
    }
}
