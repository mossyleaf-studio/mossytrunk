<?php

declare(strict_types=1);

namespace App\Purchasing\Application\ListSupplierOrders;

use App\Purchasing\Application\SupplierOrderView;
use App\Purchasing\Domain\SupplierOrderRepository;

final readonly class ListSupplierOrdersHandler
{
    public function __construct(
        private SupplierOrderRepository $orders,
    ) {
    }

    /**
     * @return list<SupplierOrderView>
     */
    public function __invoke(): array
    {
        return array_map(SupplierOrderView::of(...), $this->orders->all());
    }
}
