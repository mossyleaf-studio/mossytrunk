<?php

declare(strict_types=1);

namespace App\Planning\Application;

use App\Event\Domain\EventRepository;
use App\Planning\Domain\Restock;
use App\Purchasing\Domain\SupplierOrderRepository;
use App\Purchasing\Domain\SupplierRepository;
use Symfony\Component\Uid\Ulid;

final readonly class RestockViews
{
    public function __construct(
        private SupplierRepository $suppliers,
        private SupplierOrderRepository $supplierOrders,
        private EventRepository $events,
    ) {
    }

    /**
     * @param list<Restock> $restocks
     *
     * @return list<RestockView>
     */
    public function of(array $restocks, PlanningDay $day): array
    {
        $events = $this->events->findByIds(Related::ids(array_map(static fn (Restock $restock): Ulid => $restock->eventId(), $restocks)));
        $suppliers = $this->suppliers->findByIds(Related::ids(array_map(static fn (Restock $restock): Ulid => $restock->supplierId(), $restocks)));
        $orders = $this->supplierOrders->findByIds(Related::ids(array_map(static fn (Restock $restock): ?Ulid => $restock->supplierOrderId(), $restocks)));

        return array_map(static fn (Restock $restock): RestockView => RestockView::of(
            $restock,
            $day,
            Related::in($suppliers, $restock->supplierId(), 'supplier'),
            Related::in($events, $restock->eventId(), 'event'),
            null === $restock->supplierOrderId() ? null : ($orders[(string) $restock->supplierOrderId()] ?? null),
        ), $restocks);
    }
}
