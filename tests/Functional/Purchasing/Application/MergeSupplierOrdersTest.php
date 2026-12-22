<?php

declare(strict_types=1);

namespace App\Tests\Functional\Purchasing\Application;

use App\Purchasing\Application\CreateSupplier\CreateSupplier;
use App\Purchasing\Application\CreateSupplier\CreateSupplierHandler;
use App\Purchasing\Application\ListSupplierOrders\ListSupplierOrdersHandler;
use App\Purchasing\Application\MergeSupplierOrders\MergeSupplierOrdersHandler;
use App\Purchasing\Application\PlaceSupplierOrder\PlaceSupplierOrderHandler;
use App\Purchasing\Application\PurchaseLine;
use App\Purchasing\Application\ReceiveSupplierOrder\ReceiveSupplierOrderHandler;
use App\Purchasing\Application\SupplierOrderDraft;
use App\Purchasing\Domain\Exception\SupplierOrdersNotMergeable;
use App\Stock\Application\GetProductStock\GetProductStockHandler;
use App\Tests\Support\PlacesSupplierOrders;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

final class MergeSupplierOrdersTest extends KernelTestCase
{
    use PlacesSupplierOrders;

    public function testTwoOrdersOfTheSameSupplierAreMergedLineByLine(): void
    {
        $first = $this->place([new PurchaseLine($this->sticker, null, 100, 2_000)]);
        $second = (string) self::getContainer()->get(PlaceSupplierOrderHandler::class)(new SupplierOrderDraft($this->supplierId, new \DateTimeImmutable('2026-08-20'), [new PurchaseLine($this->sticker, null, 50, 1_000), new PurchaseLine($this->tshirt, 'S', 2, 1_600)], 0, 500));

        self::getContainer()->get(MergeSupplierOrdersHandler::class)($first, $second);
        $this->clear();

        $view = $this->view($first);
        self::assertSame(['2026-08-20', 500], [$view->orderedOn, $view->deliveryFees]);
        self::assertSame([['Sticker', 150, 3_000], ['T-shirt — S', 2, 1_600]], array_map(static fn (array $line): array => [$line['label'], $line['orderedQuantity'], $line['totalPrice']], $view->lines));
        self::assertCount(1, self::getContainer()->get(ListSupplierOrdersHandler::class)());
    }

    public function testMergingReceivedOrdersKeepsTheirStockInOneLot(): void
    {
        $first = $this->place([new PurchaseLine($this->sticker, null, 100, 2_000)]);
        $second = $this->place([new PurchaseLine($this->sticker, null, 100, 4_000)]);
        foreach ([$first, $second] as $orderId) {
            self::getContainer()->get(ReceiveSupplierOrderHandler::class)($orderId, [$this->view($orderId)->lines[0]['id'] => 100]);
        }
        $this->clear();

        self::getContainer()->get(MergeSupplierOrdersHandler::class)($first, $second);
        $this->clear();

        $stock = self::getContainer()->get(GetProductStockHandler::class)($this->sticker)[0];
        self::assertSame([200, 6_000, 1], [$stock->onHand, $stock->remainingValue, \count($stock->lots)]);
        self::assertSame(30, $this->view($first)->lines[0]['unitCost']);
    }

    public function testMergingOrdersWhoseJoinedReferencesAreTooLongIsRefusedWithATranslatedReason(): void
    {
        $first = $this->placeReferenced('CMD-1');
        $second = $this->placeReferenced(str_repeat('X', 95));

        try {
            self::getContainer()->get(MergeSupplierOrdersHandler::class)($first, $second);
            self::fail('The merge must be refused.');
        } catch (SupplierOrdersNotMergeable $exception) {
            $message = self::getContainer()->get(TranslatorInterface::class)->trans($exception->getMessage(), $exception->parameters(), 'exceptions', 'fr');
            self::assertSame('Ces commandes fournisseur ne peuvent pas être fusionnées : leurs références fournisseur jointes dépasseraient 100 caractères.', $message);
        }
    }

    public function testMergingOrdersOfTwoSuppliersIsRefusedWithATranslatedReason(): void
    {
        $first = $this->place([new PurchaseLine($this->sticker, null, 10, 600)]);
        $other = (string) self::getContainer()->get(CreateSupplierHandler::class)(new CreateSupplier('Cartonnerie'))->id();
        $second = (string) self::getContainer()->get(PlaceSupplierOrderHandler::class)(new SupplierOrderDraft($other, new \DateTimeImmutable('2026-09-01'), [new PurchaseLine($this->sticker, null, 10, 600)]));

        try {
            self::getContainer()->get(MergeSupplierOrdersHandler::class)($first, $second);
            self::fail('The merge must be refused.');
        } catch (SupplierOrdersNotMergeable $exception) {
            $message = self::getContainer()->get(TranslatorInterface::class)->trans($exception->getMessage(), $exception->parameters(), 'exceptions', 'fr');
            self::assertSame('Ces commandes fournisseur ne peuvent pas être fusionnées : elles ne viennent pas du même fournisseur.', $message);
        }
    }

    private function placeReferenced(string $reference): string
    {
        return (string) self::getContainer()->get(PlaceSupplierOrderHandler::class)(new SupplierOrderDraft($this->supplierId, new \DateTimeImmutable('2026-09-01'), [new PurchaseLine($this->sticker, null, 10, 300)], supplierReference: $reference));
    }
}
