<?php

declare(strict_types=1);

namespace App\Application\Planning;

use App\Domain\Event\EventRepository;
use App\Domain\Planning\Restock;
use App\Domain\Purchasing\SupplierOrderRepository;
use App\Domain\Purchasing\SupplierRepository;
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
        $events = $this->events->findByIds(Related::ids(array_map(static fn (Restock $restock): ?Ulid => $restock->eventId(), $restocks)));
        $suppliers = $this->suppliers->findByIds(Related::ids(array_map(static fn (Restock $restock): Ulid => $restock->supplierId(), $restocks)));
        $orders = $this->supplierOrders->findByIds(Related::ids(array_map(static fn (Restock $restock): ?Ulid => $restock->supplierOrderId(), $restocks)));

        return array_map(static fn (Restock $restock): RestockView => RestockView::of(
            $restock,
            $day,
            Related::in($suppliers, $restock->supplierId(), 'supplier'),
            Related::maybe($events, $restock->eventId(), 'event'),
            null === $restock->supplierOrderId() ? null : ($orders[(string) $restock->supplierOrderId()] ?? null),
        ), $restocks);
    }
}
