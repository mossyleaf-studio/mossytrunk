<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock\Application;

use App\Order\Application\AddOrderSupplies\AddOrderSupplies;
use App\Order\Application\AddOrderSupplies\AddOrderSuppliesHandler;
use App\Order\Application\DeleteOrder\DeleteOrderHandler;
use App\Order\Application\MergeOrders\MergeOrdersHandler;
use App\Order\Application\RefundOrder\RefundOrderHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\MoveVariant\MoveVariant;
use App\Product\Application\MoveVariant\MoveVariantHandler;
use App\Sales\Application\OfferSupplies\OfferSuppliesHandler;
use App\Sales\Domain\SalesChannelRepository;
use App\Stock\Application\TakeStockCheck\CountedItem;
use App\Stock\Application\TakeStockCheck\TakeStockCheck;
use App\Stock\Application\TakeStockCheck\TakeStockCheckHandler;
use App\Tests\Support\SellsFromStock;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DeletedMergedOrderStockTest extends KernelTestCase
{
    use SellsFromStock;

    public function testDeletingAMergedOrderCountedByALaterInventoryLeavesTheCount(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        $this->restock($this->tshirt, 'S', 10, 9_000);
        $kept = $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 1)]);
        $absorbed = $this->place('2026-07-10 16:00', [new RequestedLine($this->tshirt, 'S', 2)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 9), new CountedItem($this->tshirt, 'S', 8)]));
        $this->clear();

        self::getContainer()->get(MergeOrdersHandler::class)((string) $kept->id(), (string) $absorbed->id());
        $this->clear();
        self::getContainer()->get(DeleteOrderHandler::class)((string) $kept->id());
        $this->clear();

        self::assertSame(9, $this->product($this->sticker)->onHand, 'control: the line that was not copied');
        self::assertSame(8, $this->product($this->tshirt)->onHand, 'the units were counted at the inventory');
    }

    public function testDeletingAMergedOrderWhoseSupplyWasCountedByALaterInventoryLeavesTheCount(): void
    {
        $flyer = $this->flyer();
        $this->restock($flyer, null, 100, 1_000);
        $this->restock($this->sticker, null, 10, 1_000);
        self::getContainer()->get(OfferSuppliesHandler::class)((string) self::getContainer()->get(SalesChannelRepository::class)->main()->id(), [$flyer]);
        $kept = $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 1)]);
        $absorbed = $this->place('2026-07-10 16:00', [new RequestedLine($this->sticker, null, 1)]);
        self::getContainer()->get(AddOrderSuppliesHandler::class)(new AddOrderSupplies([(string) $absorbed->id()], [new RequestedLine($flyer, null, 3)]));
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($flyer, null, 97), new CountedItem($this->sticker, null, 8)]));
        $this->clear();

        self::getContainer()->get(MergeOrdersHandler::class)((string) $kept->id(), (string) $absorbed->id());
        $this->clear();
        self::getContainer()->get(DeleteOrderHandler::class)((string) $kept->id());
        $this->clear();

        self::assertSame(97, $this->product($flyer)->onHand);
    }

    public function testDeletingAnOrderThatAbsorbedALineAfterAnInventoryGivesBackOnlyTheAbsorbedUnit(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        $kept = $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 1)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 9)]));
        $absorbed = $this->place('2026-07-11 10:00', [new RequestedLine($this->sticker, null, 1)]);
        $this->clear();
        self::assertSame(8, $this->product($this->sticker)->onHand);

        self::getContainer()->get(MergeOrdersHandler::class)((string) $kept->id(), (string) $absorbed->id());
        $this->clear();
        self::getContainer()->get(DeleteOrderHandler::class)((string) $kept->id());
        $this->clear();

        self::assertSame(9, $this->product($this->sticker)->onHand);
    }

    public function testDeletingAnOrderThatAbsorbedASupplyAfterAnInventoryGivesBackOnlyTheAbsorbedUnits(): void
    {
        $flyer = $this->flyer();
        $this->restock($flyer, null, 100, 1_000);
        $this->restock($this->sticker, null, 10, 1_000);
        self::getContainer()->get(OfferSuppliesHandler::class)((string) self::getContainer()->get(SalesChannelRepository::class)->main()->id(), [$flyer]);
        $kept = $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 1)]);
        $absorbed = $this->place('2026-07-11 10:00', [new RequestedLine($this->sticker, null, 1)]);
        self::getContainer()->get(AddOrderSuppliesHandler::class)(new AddOrderSupplies([(string) $kept->id()], [new RequestedLine($flyer, null, 3)]));
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($flyer, null, 97), new CountedItem($this->sticker, null, 9)]));
        self::getContainer()->get(AddOrderSuppliesHandler::class)(new AddOrderSupplies([(string) $absorbed->id()], [new RequestedLine($flyer, null, 2)]));
        $this->clear();
        self::assertSame(95, $this->product($flyer)->onHand);

        self::getContainer()->get(MergeOrdersHandler::class)((string) $kept->id(), (string) $absorbed->id());
        $this->clear();
        self::getContainer()->get(DeleteOrderHandler::class)((string) $kept->id());
        $this->clear();

        self::assertSame(97, $this->product($flyer)->onHand);
    }

    public function testDeletingAnOrderWhoseLineAbsorbedAMovedVariantAfterAnInventoryGivesBackOnlyTheUnitsTakenAfter(): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 2_000, 900, ['M']);
        $this->restock($this->tshirt, 'S', 10, 9_000);
        $this->restock($hoodie, 'M', 10, 9_000);
        $order = $this->place('2026-07-10 15:00', [new RequestedLine($this->tshirt, 'S', 1)]);
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->tshirt, 'S', 9), new CountedItem($hoodie, 'M', 10)]));
        $late = $this->place('2026-07-11 10:00', [new RequestedLine($hoodie, 'M', 1)]);
        self::getContainer()->get(MergeOrdersHandler::class)((string) $order->id(), (string) $late->id());
        $this->clear();

        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();
        self::assertSame(18, $this->product($hoodie)->onHand);
        self::getContainer()->get(DeleteOrderHandler::class)((string) $order->id());
        $this->clear();

        self::assertSame(19, $this->product($hoodie)->onHand);
    }

    public function testDeletingARefundedOrderWhoseLinesAMoveJoinedErasesBothReturns(): void
    {
        $hoodie = (string) self::createProduct('Hoodie', 2_000, 900, ['M']);
        $this->restock($hoodie, 'M', 10, 9_000);
        $this->restock($this->tshirt, 'S', 10, 9_000);
        $refunded = $this->place('2026-07-10 15:00', [new RequestedLine($hoodie, 'M', 2), new RequestedLine($this->tshirt, 'S', 3)]);
        self::getContainer()->get(RefundOrderHandler::class)((string) $refunded->id());
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($hoodie, 'M', 8), new CountedItem($this->tshirt, 'S', 10)]));
        $this->clear();
        self::getContainer()->get(MoveVariantHandler::class)(new MoveVariant($this->tshirt, 'S', $hoodie, null, 'M'));
        $this->clear();
        $this->place('2026-07-11 10:00', [new RequestedLine($hoodie, 'M', 4)]);
        $this->clear();
        self::assertSame(16, $this->product($hoodie)->onHand);

        self::getContainer()->get(DeleteOrderHandler::class)((string) $refunded->id());
        $this->clear();

        self::assertSame(16, $this->product($hoodie)->onHand);
        $lines = array_map(static fn (array $line): array => [$line['expected'], $line['unexplained']], $this->checks()[0]->lines);
        self::assertSame([[10, 0], [10, 0]], $lines);
    }
}
