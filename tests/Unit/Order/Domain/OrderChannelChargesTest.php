<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order\Domain;

use App\Discount\Domain\DiscountRule;
use App\Discount\Domain\DiscountTrigger;
use App\Order\Domain\Basket;
use App\Order\Domain\EventReference;
use App\Order\Domain\ImportedReceipt;
use App\Order\Domain\NoChannelCharges;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderMerge;
use App\Order\Domain\PaymentMethod;
use App\Product\Domain\Product;
use App\Shared\Domain\ChannelCostKind;
use App\Shared\Domain\ChannelRate;
use App\Shared\Domain\CostLabel;
use App\Shared\Domain\DateRange;
use App\Shared\Domain\DiscountAction;
use App\Shared\Domain\Money;
use App\Shared\Domain\OrderCharge;
use App\Shared\Domain\SellableItem;
use App\Tests\Support\MovingChannel;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class OrderChannelChargesTest extends TestCase
{
    public function testPlacingAnOrderSnapshotsTheRatesOfItsChannel(): void
    {
        $rates = [new ChannelRate('Commission', ChannelCostKind::Percent, 200)];
        $event = $this->event();
        $basket = $this->basket();
        $at = new \DateTimeImmutable('2026-07-10 15:00');
        $orders = [
            Order::place('CMD-1', TestWorkspace::get(), $event, $at, $basket, new Ulid(), $rates),
            Order::placeOn('CMD-2', new Ulid(), TestWorkspace::get(), $at, $basket, $rates),
            $this->imported($rates),
        ];

        foreach ($orders as $order) {
            self::assertSame([['label' => 'Commission', 'amount' => $order->figures()->total()->percentage(200)->amount()]], array_map(static fn (OrderCharge $charge): array => $charge->toArray(), $order->figures()->channelCharges()));
            self::assertSame($order->figures()->total()->percentage(200)->amount(), $order->figures()->channelCosts()->amount());
        }
    }

    public function testAnOrderKeepsItsRatesWhenTheChannelMoves(): void
    {
        $channel = new MovingChannel(200);
        $order = $this->priced(10_000, $channel->rates());
        self::assertSame(200, $order->figures()->channelCosts()->amount());
        $channel->moveTo(300);

        $rule = $this->manualRule(DiscountAction::amountOff(Money::cents(1_000)));
        $order->discounts()->grant($rule->grantOn(...));
        self::assertSame(180, $order->figures()->channelCosts()->amount());

        $order->discounts()->withdraw($rule->id());
        self::assertSame(200, $order->figures()->channelCosts()->amount());
    }

    public function testSplittingALineAndSettlingAFeeKeepTheRatesOfTheOrder(): void
    {
        $channel = new MovingChannel(200);
        $order = $this->imported($channel->rates());
        $channel->moveTo(300);

        $order->discounts()->splitLine($order->lines()[1]->id(), [new OrderedItem($this->sticker()->sellable(null), 3)], [], 'Remise', []);
        self::assertSame($order->figures()->total()->percentage(200)->amount(), $order->figures()->channelCosts()->amount());

        $order->settleSaleFee('sumup', 'TX1', Money::cents(30), CostLabel::of('Frais SumUp'));
        self::assertSame([$order->figures()->total()->percentage(200)->amount(), 30], array_map(static fn (OrderCharge $charge): int => $charge->amount->amount(), $order->figures()->channelCharges()));
        self::assertSame('Frais SumUp', $order->figures()->channelCharges()[1]->label);
    }

    public function testRecomputingChargesTheCurrentRatesOfTheChannel(): void
    {
        $channel = new MovingChannel(200);
        $order = $this->priced(10_000, $channel->rates());
        $channel->moveTo(300);

        $order->recomputeCharges($channel);

        self::assertSame(300, $order->figures()->channelCosts()->amount());
        self::assertSame(300, $order->figures()->channelCharges()[0]->amount->amount());
    }

    public function testMergingChargesTheCurrentRatesOfTheChannelOnTheNewTotal(): void
    {
        $channel = new MovingChannel(200);
        $order = $this->priced(10_000, $channel->rates(), $channelId = new Ulid());
        $channel->moveTo(300);

        (new OrderMerge())->absorb($order, $this->priced(10_000, $channel->rates(), $channelId), $channel);

        self::assertSame(600, $order->figures()->channelCosts()->amount());
    }

    public function testRecomputingReplacesTheRatesWithTheOnesOfThePolicy(): void
    {
        $order = $this->priced(10_000, [new ChannelRate('Commission', ChannelCostKind::Percent, 200)]);

        $order->recomputeCharges(new NoChannelCharges());

        self::assertSame([0, []], [$order->figures()->channelCosts()->amount(), $order->figures()->channelCharges()]);
    }

    public function event(): EventReference
    {
        return new EventReference(new Ulid(), 'Japan Expo', DateRange::fromDates(new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')));
    }

    public function sticker(): Product
    {
        return Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());
    }

    public function basket(): Basket
    {
        return new Basket([new OrderedItem($this->sticker()->sellable(null), 3)]);
    }

    /**
     * @param list<ChannelRate> $rates
     */
    private function priced(int $cents, array $rates, ?Ulid $channel = null): Order
    {
        $item = Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents($cents), TestProductType::get(), TestMoment::get());

        return Order::placeOn('CMD-1', $channel ?? new Ulid(), TestWorkspace::get(), new \DateTimeImmutable('2026-07-10 15:00'), new Basket([new OrderedItem($item->sellable(null), 1)]), $rates);
    }

    /**
     * @param list<ChannelRate> $rates
     */
    private function imported(array $rates): Order
    {
        $items = [new OrderedItem($this->sticker()->sellable(null), 1), new OrderedItem(SellableItem::unknown('Divers', Money::cents(1_000)), 1)];

        return Order::imported('CMD-1', TestWorkspace::get(), null, new Ulid(), $items, new ImportedReceipt('sumup', 'TX1', 'TX1', new \DateTimeImmutable('2026-07-10 15:00'), Money::cents(1_400), Money::zero(), PaymentMethod::Card, null, [], 'Remise', CostLabel::of('Frais SumUp')), $rates);
    }

    private function manualRule(DiscountAction $action): DiscountRule
    {
        return DiscountRule::create(TestWorkspace::get(), 'Fidélité', [], $action, null, DiscountTrigger::Manual);
    }
}
