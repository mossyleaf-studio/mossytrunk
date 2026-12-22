<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Purchasing\Application\CreateSupplier\CreateSupplier;
use App\Purchasing\Application\CreateSupplier\CreateSupplierHandler;
use App\Purchasing\Application\GetSupplierOrder\GetSupplierOrderHandler;
use App\Purchasing\Application\PlaceSupplierOrder\PlaceSupplierOrderHandler;
use App\Purchasing\Application\PurchaseLine;
use App\Purchasing\Application\SupplierOrderDraft;
use App\Purchasing\Application\SupplierOrderView;

trait PlacesSupplierOrders
{
    use ActsAsUser;
    use CreatesProducts;

    private string $supplierId;
    private string $sticker;
    private string $tshirt;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        $this->supplierId = (string) self::getContainer()->get(CreateSupplierHandler::class)(new CreateSupplier('Imprimerie du Lac'))->id();
        $this->sticker = (string) self::createProduct('Sticker', 400, 30);
        $this->tshirt = (string) self::createProduct('T-shirt', 2_000, 900, ['S', 'M']);
    }

    /**
     * @param list<PurchaseLine> $lines
     */
    private function place(array $lines): string
    {
        return (string) self::getContainer()->get(PlaceSupplierOrderHandler::class)(new SupplierOrderDraft($this->supplierId, new \DateTimeImmutable('2026-09-01'), $lines));
    }

    private function view(string $orderId): SupplierOrderView
    {
        return self::getContainer()->get(GetSupplierOrderHandler::class)($orderId);
    }

    private function clear(): void
    {
        self::getContainer()->get('doctrine')->getManager()->clear();
    }
}
