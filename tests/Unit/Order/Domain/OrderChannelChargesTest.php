<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order\Domain;

use App\Discount\Domain\DiscountRule;
use App\Discount\Domain\DiscountTrigger;
use App\Order\Domain\Basket;
use App\Order\Domain\ChannelChargePolicy;
use App\Order\Domain\ImportedReceipt;
use App\Order\Domain\NoChannelCharges;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\PaymentMethod;
use App\Product\Domain\Product;
use App\Shared\Domain\DiscountAction;
use App\Shared\Domain\Money;
use App\Shared\Domain\OrderCharge;
use App\Shared\Domain\SellableItem;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class OrderChannelChargesTest extends TestCase
{
    private const int FEE = 777;

    /**
     * @param callable(self, ChannelChargePolicy): Order $mutate
     */
    #[DataProvider('mutations')]
    public function testEveryMutationThatChangesTheTotalRecordsTheChannelCharges(callable $mutate): void
    {
        $order = $mutate($this, self::charging());

        self::assertSame(self::FEE, $order->channelCosts()->amount());
        self::assertSame([self::FEE], array_map(static fn (OrderCharge $charge): int => $charge->amount->amount(), $order->channelCharges()));
    }

    /**
     * @return iterable<string, array{callable(self, ChannelChargePolicy): Order}>
     */
    public static function mutations(): iterable
    {
        yield 'place' => [static fn (self $test, ChannelChargePolicy $charges): Order => Order::place('CMD-1', TestWorkspace::get(), $test->event(), new \DateTimeImmutable('2026-07-10 15:00'), $test->basket(), new Ulid(), $charges)];
        yield 'place on a channel' => [static fn (self $test, ChannelChargePolicy $charges): Order => Order::placeOn('CMD-1', new Ulid(), TestWorkspace::get(), new \DateTimeImmutable('2026-07-10 15:00'), $test->basket(), $charges)];
        yield 'import' => [static fn (self $test, ChannelChargePolicy $charges): Order => $test->imported($charges)];
        yield 'merge' => [static function (self $test, ChannelChargePolicy $charges): Order {
            $channel = new Ulid();
            $order = $test->plain($channel);
            $order->absorb($test->plain($channel), $charges);

            return $order;
        }];
        yield 'grant a discount' => [static function (self $test, ChannelChargePolicy $charges): Order {
            $order = $test->plain();
            $order->grantDiscount($test->manualRule()->grantOn(...), $charges);

            return $order;
        }];
        yield 'withdraw a discount' => [static function (self $test, ChannelChargePolicy $charges): Order {
            $order = $test->plain();
            $rule = $test->manualRule();
            $order->grantDiscount($rule->grantOn(...), new NoChannelCharges());
            $order->withdrawDiscount($rule->id(), $charges);

            return $order;
        }];
        yield 'split a line' => [static function (self $test, ChannelChargePolicy $charges): Order {
            $order = $test->imported(new NoChannelCharges());
            $order->splitLine($order->lines()[1]->id(), [new OrderedItem($test->sticker()->sellable(null), 3)], [], 'Remise', [], $charges);

            return $order;
        }];
        yield 'settle a sale fee' => [static function (self $test, ChannelChargePolicy $charges): Order {
            $order = $test->imported(new NoChannelCharges());
            $order->settleSaleFee('sumup', 'TX1', Money::cents(30), $charges);

            return $order;
        }];
        yield 'recompute' => [static function (self $test, ChannelChargePolicy $charges): Order {
            $order = $test->plain();
            $order->chargeChannelCosts($charges);

            return $order;
        }];
    }

    public function testAMutationReplacesTheChargesOfTheOrderWithTheOnesOfThePolicy(): void
    {
        $order = $this->plain();
        $order->chargeChannelCosts(self::charging());
        $order->chargeChannelCosts(new NoChannelCharges());

        self::assertSame([0, []], [$order->channelCosts()->amount(), $order->channelCharges()]);
    }

    public function event(): \App\Order\Domain\EventReference
    {
        return new \App\Order\Domain\EventReference(new Ulid(), 'Japan Expo', \App\Shared\Domain\DateRange::fromDates(new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')));
    }

    public function sticker(): Product
    {
        return Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get());
    }

    public function basket(): Basket
    {
        return new Basket([new OrderedItem($this->sticker()->sellable(null), 3)]);
    }

    public function plain(?Ulid $channel = null): Order
    {
        return Order::placeOn('CMD-1', $channel ?? new Ulid(), TestWorkspace::get(), new \DateTimeImmutable('2026-07-10 15:00'), $this->basket(), new NoChannelCharges());
    }

    public function imported(ChannelChargePolicy $charges): Order
    {
        $items = [new OrderedItem($this->sticker()->sellable(null), 1), new OrderedItem(SellableItem::unknown('Divers', Money::cents(1_000)), 1)];

        return Order::imported('CMD-1', TestWorkspace::get(), null, new Ulid(), $items, new ImportedReceipt('sumup', 'TX1', 'TX1', new \DateTimeImmutable('2026-07-10 15:00'), Money::cents(1_400), Money::zero(), PaymentMethod::Card, null, [], 'Remise'), $charges);
    }

    public function manualRule(): DiscountRule
    {
        return DiscountRule::create(TestWorkspace::get(), 'Fidélité', [], DiscountAction::percentOff(1_000), null, DiscountTrigger::manual());
    }

    private static function charging(): ChannelChargePolicy
    {
        return new class(self::FEE) implements ChannelChargePolicy {
            public function __construct(private int $cents)
            {
            }

            public function chargesOn(Order $order): array
            {
                return [new OrderCharge('Fee', Money::cents($this->cents))];
            }
        };
    }
}
