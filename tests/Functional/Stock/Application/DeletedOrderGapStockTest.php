<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock\Application;

use App\Order\Application\AddOrderSupplies\AddOrderSupplies;
use App\Order\Application\AddOrderSupplies\AddOrderSuppliesHandler;
use App\Order\Application\DeleteOrder\DeleteOrderHandler;
use App\Order\Application\DeleteOrders\DeleteOrders;
use App\Order\Application\DeleteOrders\DeleteOrdersHandler;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\MergeOrders\MergeOrdersHandler;
use App\Order\Application\RefundOrder\RefundOrderHandler;
use App\Order\Application\RemoveOrderSupply\RemoveOrderSupplyHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\MoveVariant\MoveVariant;
use App\Product\Application\MoveVariant\MoveVariantHandler;
use App\Sales\Application\OfferSupplies\OfferSuppliesHandler;
use App\Sales\Domain\SalesChannelRepository;
use App\Stock\Application\DismissDiscrepancy\DismissDiscrepancyHandler;
use App\Stock\Application\TakeStockCheck\CountedItem;
use App\Stock\Application\TakeStockCheck\TakeStockCheck;
use App\Stock\Application\TakeStockCheck\TakeStockCheckHandler;
use App\Tests\Support\SellsFromStock;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DeletedOrderGapStockTest extends KernelTestCase
{
    use SellsFromStock;

    public function testDeletingASelectionThatExplainedAGapFlagsItAllAgain(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 8)]));
        $orders = array_map(fn (string $at): string => (string) $this->place($at, [new RequestedLine($this->sticker, null, 1)])->id(), ['2026-07-10 15:00', '2026-07-11 18:00']);
        $this->clear();
        self::assertSame([8, 0], [$this->product($this->sticker)->onHand, $this->checks()[0]->unexplainedUnits]);

        self::getContainer()->get(DeleteOrdersHandler::class)(new DeleteOrders($orders));
        $this->clear();

        self::assertSame([8, 2], [$this->product($this->sticker)->onHand, $this->checks()[0]->unexplainedUnits]);
    }

    public function testAnOrderTakenOnAnItemMovedSinceAdjustsTheInventoryThatCountedItAfterTheMove(): void
    {
        $this->restock($this->tshirt, 'S', 10, 1_000);
        $sale = $this->place('2026-07-10 15:00', [new RequestedLine($this->tshirt, 'S', 2)]);
        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $this->sticker, null, null));
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 8)]));
        $this->clear();

        self::getContainer()->get(DeleteOrderHandler::class)((string) $sale->id());
        $this->clear();

        self::assertSame([8, 10, 2], [$this->product($this->sticker)->onHand, $this->checks()[0]->lines[0]['expected'], $this->checks()[0]->unexplainedUnits]);
    }

    public function testTheReturnOfAMovedItemIsTakenOffTheInventoryOfTheItemItCameBackTo(): void
    {
        $this->restock($this->tshirt, 'S', 10, 1_000);
        $sale = $this->place('2026-07-10 15:00', [new RequestedLine($this->tshirt, 'S', 3)]);
        self::getContainer()->get(RefundOrderHandler::class)((string) $sale->id());
        foreach ([[$this->sticker, null, 10], [$this->tshirt, 'S', 8]] as [$product, $variant, $counted]) {
            self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($product, $variant, $counted)]));
        }
        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $this->sticker, null, null));
        $this->clear();

        self::getContainer()->get(DeleteOrderHandler::class)((string) $sale->id());
        $this->clear();

        self::assertSame([[0, 0], [10, 2]], $this->countedLines());
    }

    public function testDeletingAnOrderLeavesTheReturnsOfTheOrdersThatStay(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        $refunded = $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 2)]);
        self::getContainer()->get(RefundOrderHandler::class)((string) $refunded->id());
        $mistake = $this->place('2026-07-11 18:00', [new RequestedLine($this->sticker, null, 3)]);
        $this->clear();

        self::getContainer()->get(DeleteOrderHandler::class)((string) $mistake->id());
        $this->clear();

        self::assertSame(10, $this->product($this->sticker)->onHand);
    }

    public function testDeletingRefundedOrdersTogetherTakesEveryReturnOffTheCountThatSawThem(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        $orders = [];
        foreach ([1, 2] as $quantity) {
            $orders[] = $id = (string) $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, $quantity)])->id();
            self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 10 - $quantity)]));
            self::getContainer()->get(RefundOrderHandler::class)($id);
            self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 10)]));
        }
        $this->clear();

        self::getContainer()->get(DeleteOrdersHandler::class)(new DeleteOrders($orders));
        $this->clear();

        self::assertSame(10, $this->product($this->sticker)->onHand);
        self::assertSame([[10, 1], [9, 0], [10, 2], [8, 0]], $this->linesOldestFirst(), 'as if neither order had been placed');
    }

    public function testEveryUnitOfTheOrdersThatStayExplainsTheGapsADeletedOneReopens(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        $this->restock($this->tshirt, 'S', 10, 1_000);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 8), new CountedItem($this->tshirt, 'S', 8)]));
        $both = [new RequestedLine($this->sticker, null, 2), new RequestedLine($this->tshirt, 'S', 2)];
        $mistake = $this->place('2026-07-10 15:00', $both);
        $first = $this->place('2026-07-10 16:00', [new RequestedLine($this->tshirt, 'S', 1), new RequestedLine($this->sticker, null, 1)]);
        $second = $this->place('2026-07-10 17:00', [new RequestedLine($this->sticker, null, 1)]);
        self::getContainer()->get(MergeOrdersHandler::class)((string) $first->id(), (string) $second->id());
        $this->clear();

        self::getContainer()->get(DeleteOrderHandler::class)((string) $mistake->id());
        $this->clear();

        self::assertSame([8, 8], [$this->product($this->sticker)->onHand, $this->product($this->tshirt)->onHand]);
        self::assertSame(1, $this->checks()[0]->unexplainedUnits);
    }

    public function testDeletingASelectionCountedSinceReshapesTheGapOfEveryProductAndVariant(): void
    {
        $items = [[$this->sticker, null], [$this->tshirt, 'S'], [$this->tshirt, 'M']];
        foreach ($items as [$product, $variant]) {
            $this->restock($product, $variant, 10, 1_000);
        }
        $lines = array_map(static fn (array $item): RequestedLine => new RequestedLine($item[0], $item[1], 1), $items);
        $order = $this->place('2026-07-10 15:00', $lines);
        foreach ($items as [$product, $variant]) {
            self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($product, $variant, 8)]));
        }
        $this->clear();

        self::getContainer()->get(DeleteOrdersHandler::class)(new DeleteOrders([(string) $order->id()]));
        $this->clear();

        self::assertSame([8, 16, [2, 2, 2]], [$this->product($this->sticker)->onHand, $this->product($this->tshirt)->onHand, array_column($this->checks(), 'unexplainedUnits')]);
    }

    public function testASupplyTakenBackAfterACountWidensWhatTheCountSaysWasUsed(): void
    {
        $flyer = $this->flyer();
        $this->restock($flyer, null, 10, 1_000);
        self::getContainer()->get(OfferSuppliesHandler::class)((string) self::getContainer()->get(SalesChannelRepository::class)->main()->id(), [$flyer]);
        $order = (string) $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 1)])->id();
        self::getContainer()->get(AddOrderSuppliesHandler::class)(new AddOrderSupplies([$order], [new RequestedLine($flyer, null, 2)]));
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($flyer, null, 6)]));
        $this->clear();
        $supplyId = self::getContainer()->get(GetOrderHandler::class)($order)->supplies[0]['id'];

        self::getContainer()->get(RemoveOrderSupplyHandler::class)($order, $supplyId);
        $this->clear();

        self::assertSame([6, 10], [$this->product($flyer)->onHand, $this->checks()[0]->lines[0]['expected']]);
    }

    public function testDeletingAnOrderThatExplainedAnInventoryGapFlagsTheGapAgain(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 2)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 5)]));
        $late = $this->place('2026-07-11 18:00', [new RequestedLine($this->sticker, null, 2)]);
        $this->clear();
        self::assertSame([5, 1], [$this->product($this->sticker)->onHand, $this->checks()[0]->unexplainedUnits]);

        self::getContainer()->get(DeleteOrderHandler::class)((string) $late->id());
        $this->clear();

        self::assertSame([5, 3], [$this->product($this->sticker)->onHand, $this->checks()[0]->unexplainedUnits]);
    }

    public function testDeletingAnOrderThatExplainedAClassedGapReopensItsUnits(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 2)]);
        $checkId = (string) self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 5)]));
        $late = $this->place('2026-07-11 18:00', [new RequestedLine($this->sticker, null, 2)]);
        self::getContainer()->get(DismissDiscrepancyHandler::class)($checkId, $this->checks()[0]->lines[0]['id']);
        $this->clear();
        self::assertSame([5, 0], [$this->product($this->sticker)->onHand, $this->checks()[0]->unexplainedUnits]);

        self::getContainer()->get(DeleteOrderHandler::class)((string) $late->id());
        $this->clear();

        self::assertSame([5, 2, true], [$this->product($this->sticker)->onHand, $this->checks()[0]->unexplainedUnits, $this->checks()[0]->lines[0]['dismissed']]);
    }

    public function testDeletingAnOrderThatShapedAnInventoryGapChangesWhatLaterOrdersExplained(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        $early = $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 2)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 8)]));
        $this->place('2026-07-11 18:00', [new RequestedLine($this->sticker, null, 1)]);
        $this->clear();
        self::assertSame([7, 0], [$this->product($this->sticker)->onHand, $this->checks()[0]->unexplainedUnits]);

        self::getContainer()->get(DeleteOrderHandler::class)((string) $early->id());
        $this->clear();

        self::assertSame([8, 1], [$this->product($this->sticker)->onHand, $this->checks()[0]->unexplainedUnits], 'ten units, counted eight: two missing, one explained by the later order');
    }

    public function testDeletingAnOrderAfterAMoveIgnoresTheOrdersTakenOnTheTargetBeforeIt(): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 4_000, 1_500, ['M']);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->tshirt, 'S', 7)]));
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->tshirt, 'S', 6)]));
        $this->place('2026-07-10 15:00', [new RequestedLine($hoodie, 'M', 4)]);
        $this->clear();
        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();
        $late = $this->place('2026-07-11 18:00', [new RequestedLine($hoodie, 'M', 4)]);
        $this->clear();

        self::getContainer()->get(DeleteOrderHandler::class)((string) $late->id());
        $this->clear();

        self::assertSame(2, $this->product($hoodie)->onHand);
        self::assertSame([1, 0], array_map(static fn ($check): int => $check->unexplainedUnits, $this->checks()));
    }

    public function testDeletingAnOrderCountedThenMovedOntoAnotherCountedItemGivesItsUnitBack(): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 4_000, 1_500, ['M']);
        $order = $this->place('2026-07-10 15:00', [new RequestedLine($this->tshirt, 'S', 1)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($hoodie, 'M', 1)]));
        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();
        self::assertSame(0, $this->product($hoodie)->onHand);

        self::getContainer()->get(DeleteOrderHandler::class)((string) $order->id());
        $this->clear();

        self::assertSame(1, $this->product($hoodie)->onHand);
    }

    public function testCancellingAReturnMovedWithItsVariantAfterAnInventoryLeavesTheCount(): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 4_000, 1_500, ['M']);
        $this->restock($this->tshirt, 'S', 10, 9_000);
        $order = $this->place('2026-07-10 15:00', [new RequestedLine($this->tshirt, 'S', 4)]);
        self::getContainer()->get(RefundOrderHandler::class)((string) $order->id());
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->tshirt, 'S', 10)]));
        $this->clear();

        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();
        self::getContainer()->get(DeleteOrderHandler::class)((string) $order->id());
        $this->clear();

        self::assertSame(10, $this->product($hoodie)->onHand);
    }

    /**
     * @return list<array{int, int}>
     */
    private function countedLines(): array
    {
        $lines = [];
        foreach ($this->checks() as $check) {
            foreach ($check->lines as $line) {
                $lines[] = [$line['expected'], $check->unexplainedUnits];
            }
        }
        sort($lines);

        return $lines;
    }

    /**
     * @return list<array{int, int}>
     */
    private function linesOldestFirst(): array
    {
        $lines = [];
        foreach (array_reverse($this->checks()) as $check) {
            foreach ($check->lines as $line) {
                $lines[] = [$line['expected'], $check->unexplainedUnits];
            }
        }

        return $lines;
    }
}
