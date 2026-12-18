<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order\Domain;

use App\Discount\Domain\DiscountRule;
use App\Discount\Domain\DiscountTrigger;
use App\Order\Domain\Exception\ManualDiscountBlocksSettlement;
use App\Order\Domain\Exception\RefundedOrderLocked;
use App\Order\Domain\ImportedReceipt;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderLine;
use App\Order\Domain\PaymentMethod;
use App\Product\Domain\Product;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\CostLabel;
use App\Shared\Domain\DiscountAction;
use App\Shared\Domain\Money;
use App\Tests\Support\DomainExceptions;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class OrderSettleChargeTest extends TestCase
{
    public function testWhatTheServiceChargedAboveTheRecordedGoodsBecomesANegativeDiscountSharedBetweenTheLines(): void
    {
        $order = $this->etsyOrder(1_800);

        $order->discounts()->settleCharge(Money::cents(1_860), 'Remise Etsy');

        self::assertEquals([new AppliedDiscount('Remise Etsy', Money::cents(-60))], $order->appliedDiscounts());
        self::assertSame([1_800, -60, 1_960], [$order->figures()->subtotal()->amount(), $order->figures()->discountTotal()->amount(), $order->figures()->total()->amount()]);
        self::assertSame(-60, array_sum(array_map(static fn (OrderLine $line): int => $line->discount()->amount(), $order->lines())));
    }

    public function testWhatTheServiceChargedBelowTheRecordedGoodsAddsToTheExistingDiscount(): void
    {
        $order = $this->etsyOrder(1_700);

        $order->discounts()->settleCharge(Money::cents(1_500), 'Remise Etsy');

        self::assertEquals([new AppliedDiscount('Remise Etsy', Money::cents(300))], $order->appliedDiscounts());
        self::assertSame(1_600, $order->figures()->total()->amount());
    }

    public function testAnOrderThatAlreadyMatchesChangesNothingAndASecondSettlementEither(): void
    {
        $order = $this->etsyOrder(1_800);
        $order->discounts()->settleCharge(Money::cents(1_860), 'Remise Etsy');
        $settled = $order->appliedDiscounts();

        $order->discounts()->settleCharge(Money::cents(1_860), 'Remise Etsy');

        self::assertSame($settled, $order->appliedDiscounts());
        self::assertSame(1_960, $order->figures()->total()->amount());
    }

    public function testARefundedOrderIsLocked(): void
    {
        $order = $this->etsyOrder(1_800);
        $order->refund(new \DateTimeImmutable('2026-10-03'));

        DomainExceptions::assertThrown(new RefundedOrderLocked('CMD-1'), fn () => $order->discounts()->settleCharge(Money::cents(1_860), 'Remise Etsy'));
    }

    public function testAnOrderCarryingAManualDiscountIsRefusedBecauseTheDiscountMovesWithTheGap(): void
    {
        $order = $this->etsyOrder(1_800);
        $order->discounts()->grant(DiscountRule::create(TestWorkspace::get(), 'Cadeau', [], DiscountAction::percentOff(1_000), null, DiscountTrigger::Manual)->grantOn(...));

        DomainExceptions::assertThrown(new ManualDiscountBlocksSettlement(), fn () => $order->discounts()->settleCharge(Money::cents(1_700), 'Remise Etsy'));
    }

    private function etsyOrder(int $charged): Order
    {
        $sticker = Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());
        $items = [new OrderedItem($sticker->sellable(null)->at(Money::cents(300)), 6)];

        return Order::imported('CMD-1', TestWorkspace::get(), null, null, $items, new ImportedReceipt('etsy', '310', 'ETSY-310', new \DateTimeImmutable('2026-10-02 09:00'), Money::cents($charged), Money::cents(100), PaymentMethod::Card, null, [], 'Remise Etsy', CostLabel::of('Frais')), []);
    }
}
