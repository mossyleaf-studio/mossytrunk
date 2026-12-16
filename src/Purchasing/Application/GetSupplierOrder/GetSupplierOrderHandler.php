<?php

declare(strict_types=1);

namespace App\Purchasing\Application\GetSupplierOrder;

use App\Purchasing\Application\SupplierOrderView;
use App\Purchasing\Domain\SupplierOrderRepository;
use Symfony\Component\Uid\Ulid;

final readonly class GetSupplierOrderHandler
{
    public function __construct(
        private SupplierOrderRepository $orders,
    ) {
    }

    public function __invoke(string $orderId): SupplierOrderView
    {
        return SupplierOrderView::of($this->orders->get(Ulid::fromString($orderId)));
    }
}
