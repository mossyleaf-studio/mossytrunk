<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sales\Domain;

use App\Event\Domain\Event;
use App\Event\Domain\ExpenseShares;
use App\Fixtures\ChannelCharges;
use App\Order\Domain\Basket;
use App\Order\Domain\EventReference;
use App\Order\Domain\Exception\NegativePostage;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderMerge;
use App\Product\Domain\Product;
use App\Reporting\Domain\SalesFigures;
use App\Sales\Domain\Exception\EmptyCostLabel;
use App\Sales\Domain\Exception\RateAboveHundredPercent;
use App\Sales\Domain\SalesChannel;
use App\Shared\Domain\ChannelCostKind;
use App\Shared\Domain\ChannelRate;
use App\Shared\Domain\DateRange;
use App\Shared\Domain\Exception\CostLabelTooLong;
use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Domain\Money;
use App\Tests\Support\RecordedSales;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;

final class ChannelCostTest extends TestCase
{
    private ?Event $event = null;

    public function testAChannelChargesAFixedAmountAndAPercentageOfEachOrder(): void
    {
        $etsy = $this->etsy();

        self::assertSame([['label' => 'Transaction', 'amount' => 20], ['label' => 'Commission', 'amount' => 98]], array_map(static fn (ChannelRate $rate): array => $rate->on(Money::cents(1_500))->toArray(), $etsy->rates()));
    }

    public function testAnOrderKeepsTheChargesOfItsChannelAndItsPostage(): void
    {
        $etsy = $this->etsy();
        $order = $this->order($etsy, 1);
        self::assertSame(118, $order->figures()->channelCosts()->amount());

        $etsy->removeCost($etsy->costs()[0]->id());
        self::assertSame(118, $order->figures()->channelCosts()->amount());
        $order->recomputeCharges(new ChannelCharges($etsy));
        self::assertSame(98, $order->figures()->channelCosts()->amount());

        $order->stamp(Money::cents(196));
        self::assertSame(294, $order->figures()->channelCosts()->amount());
    }

    public function testAnAbsorbedOrderAddsItsPostageAndTheChargesFollowTheNewTotal(): void
    {
        $etsy = $this->etsy();
        $order = $this->order($etsy, 1);
        $other = $this->order($etsy, 1);
        $other->stamp(Money::cents(100));

        (new OrderMerge())->absorb($order, $other, new ChannelCharges($etsy));

        self::assertSame([20, 195, 100], [$order->figures()->channelCharges()[0]->amount->amount(), $order->figures()->channelCharges()[1]->amount->amount(), $order->billing()->postage()->amount()]);
    }

    public function testTheEventResultSubtractsSuppliesAndChannelCosts(): void
    {
        $etsy = $this->etsy();
        $order = $this->order($etsy, 1);
        $order->stamp(Money::cents(200));

        $result = SalesFigures::of(RecordedSales::totals([$order]), ExpenseShares::among([$event = $this->event ?? self::fail('no event')])->totalOf($event));

        self::assertSame([318, 1_500 - 318 - 192], [$result->channelCosts->amount(), $result->result->amount()]);
    }

    public function testACostLabelIsMeasuredInTheDomain(): void
    {
        $channel = $this->etsy();
        $cost = $channel->addCost(str_repeat('é', 100), ChannelCostKind::Fixed, 10);
        self::assertSame(100, mb_strlen($cost->label()));

        $this->expectException(CostLabelTooLong::class);
        $channel->reviseCost($cost->id(), str_repeat('é', 101), ChannelCostKind::Fixed, 10);
    }

    public function testACostNeedsALabelAndNoNegativeAmount(): void
    {
        $this->expectException(EmptyCostLabel::class);
        $this->etsy()->addCost(' ', ChannelCostKind::Fixed, 10);
    }

    public function testACostIsNeverNegative(): void
    {
        $this->expectException(NegativeAmount::class);
        $this->etsy()->addCost('Remise', ChannelCostKind::Fixed, -10);
    }

    public function testAPercentCostIsNeverAboveAHundredPercent(): void
    {
        $this->expectException(RateAboveHundredPercent::class);
        $this->etsy()->addCost('Commission', ChannelCostKind::Percent, 10_001);
    }

    public function testPostageIsNeverNegative(): void
    {
        $this->expectException(NegativePostage::class);
        $this->order($this->etsy(), 1)->stamp(Money::cents(-1));
    }

    private function etsy(): SalesChannel
    {
        $etsy = SalesChannel::open(TestWorkspace::get(), 'Etsy', TestMoment::get());
        $etsy->addCost('Transaction', ChannelCostKind::Fixed, 20);
        $etsy->addCost('Commission', ChannelCostKind::Percent, 650);

        return $etsy;
    }

    private function order(SalesChannel $channel, int $quantity): Order
    {
        $event = $this->event ??= Event::schedule(TestWorkspace::get(), 'Salon', 'Lyon', DateRange::fromDates(new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-09')));
        $print = Product::create(TestWorkspace::get(), 'PRT', 'Print', Money::cents(1_500), TestProductType::get(), TestMoment::get());

        $order = Order::place('CMD-1', TestWorkspace::get(), new EventReference($event->id(), $event->name(), $event->period()), new \DateTimeImmutable('2026-07-09 14:00', new \DateTimeZone('Europe/Paris')), new Basket([new OrderedItem($print->sellable(null), $quantity)]), $channel->id(), $channel->rates());

        return $order;
    }
}
