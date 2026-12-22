<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock\Application;

use App\Product\Application\MoveVariant\MoveVariant;
use App\Product\Application\MoveVariant\MoveVariantHandler;
use App\Purchasing\Application\CreateSupplier\CreateSupplier;
use App\Purchasing\Application\CreateSupplier\CreateSupplierHandler;
use App\Purchasing\Application\GetSupplierOrder\GetSupplierOrderHandler;
use App\Purchasing\Application\MergeSupplierOrders\MergeSupplierOrdersHandler;
use App\Purchasing\Application\PlaceSupplierOrder\PlaceSupplierOrderHandler;
use App\Purchasing\Application\PurchaseLine;
use App\Purchasing\Application\ReceiveSupplierOrder\ReceiveSupplierOrderHandler;
use App\Purchasing\Application\SupplierOrderDraft;
use App\Tests\Support\SellsFromStock;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class MergedParcelStockTest extends KernelTestCase
{
    use SellsFromStock;

    public function testMergingParcelsAfterAMoveKeepsTheMovedUnits(): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 4_000, 1_500, ['M']);
        $supplierId = (string) self::getContainer()->get(CreateSupplierHandler::class)(new CreateSupplier('Imprimerie du Lac'))->id();
        $first = $this->receivedParcel($supplierId, [new PurchaseLine($this->sticker, null, 7, 700), new PurchaseLine($this->tshirt, 'S', 2, 1_800)]);
        $second = $this->receivedParcel($supplierId, [new PurchaseLine($this->sticker, null, 1, 100)]);
        $this->clear();
        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();

        self::getContainer()->get(MergeSupplierOrdersHandler::class)($first, $second);
        $this->clear();

        self::assertSame([2, 8], [$this->product($hoodie)->onHand, $this->product($this->sticker)->onHand]);
    }

    public function testMergingParcelsAfterAMoveOntoAnItemOfTheSameParcelAddsTheUnits(): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 4_000, 1_500, ['M']);
        $supplierId = (string) self::getContainer()->get(CreateSupplierHandler::class)(new CreateSupplier('Imprimerie du Lac'))->id();
        $first = $this->receivedParcel($supplierId, [new PurchaseLine($hoodie, 'M', 3, 3_000), new PurchaseLine($this->tshirt, 'S', 2, 1_800)]);
        $second = $this->receivedParcel($supplierId, [new PurchaseLine($this->sticker, null, 1, 100)]);
        $this->clear();
        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();

        self::getContainer()->get(MergeSupplierOrdersHandler::class)($first, $second);
        $this->clear();

        self::assertSame(5, $this->product($hoodie)->onHand);
        $lines = self::getContainer()->get(GetSupplierOrderHandler::class)($first)->lines;
        self::assertSame([['Hoodie — M', 5, 4_800], ['Sticker', 1, 100]], array_map(static fn (array $line): array => [$line['label'], $line['orderedQuantity'], $line['totalPrice']], $lines));
    }

    /**
     * @param list<PurchaseLine> $lines
     */
    private function receivedParcel(string $supplierId, array $lines): string
    {
        $orderId = (string) self::getContainer()->get(PlaceSupplierOrderHandler::class)(new SupplierOrderDraft($supplierId, new \DateTimeImmutable('2026-07-01'), $lines));
        $received = [];
        foreach (self::getContainer()->get(GetSupplierOrderHandler::class)($orderId)->lines as $line) {
            $received[$line['id']] = $line['orderedQuantity'];
        }
        self::getContainer()->get(ReceiveSupplierOrderHandler::class)($orderId, $received);

        return $orderId;
    }
}
