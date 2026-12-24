<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order\Domain;

use App\Order\Domain\ChannelBilling;
use App\Order\Domain\Exception\OrderAmountTooLarge;
use App\Order\Domain\Order;
use App\Order\Domain\OrderLine;
use App\Order\Domain\OrderSupply;
use App\Order\Domain\RecordedFigures;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\ChannelCostKind;
use App\Shared\Domain\ChannelRate;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Shared\Domain\OrderCharge;
use App\Shared\Domain\SellableItem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class RecordedFiguresTest extends TestCase
{
    public function testItCarriesTheComputedFiguresAndTheChannelCharges(): void
    {
        $rates = [new ChannelRate('Commission', ChannelCostKind::Percent, 200)];

        $figures = $this->recorded(new ChannelBilling(Money::cents(150), $rates, 'Frais SumUp', Money::cents(30)));

        self::assertSame(10_000, $figures->subtotal()->amount());
        self::assertSame(1_000, $figures->discountTotal()->amount());
        self::assertSame(9_000, $figures->total()->amount());
        self::assertSame(2_000, $figures->costOfGoods()->amount());
        self::assertSame(300, $figures->suppliesCost()->amount());
        self::assertSame([['label' => 'Commission', 'amount' => 180], ['label' => 'Frais SumUp', 'amount' => 30]], array_map(static fn (OrderCharge $charge): array => $charge->toArray(), $figures->channelCharges()));
        self::assertSame(360, $figures->channelCosts()->amount());
    }

    public function testProfitIsTheTotalLessEveryCost(): void
    {
        $figures = $this->recorded(new ChannelBilling(Money::cents(150), [new ChannelRate('Commission', ChannelCostKind::Percent, 200)], null, null));

        self::assertSame(9_000 - 2_000 - 300 - 330, $figures->profit()->amount());
    }

    public function testWithoutRatesNorFeesOnlyThePostageCosts(): void
    {
        $figures = $this->recorded(new ChannelBilling(Money::cents(150), [], null, null));

        self::assertSame([], $figures->channelCharges());
        self::assertSame(150, $figures->channelCosts()->amount());
    }

    public function testAnAmountAtTheStoredLimitIsAccepted(): void
    {
        self::assertSame(2_147_483_647, $this->withOneLine(2_147_483_647)->total()->amount());
    }

    #[DataProvider('amountsOverTheStoredLimit')]
    public function testAnAmountOverTheStoredLimitIsRefused(int $price, int $cost, int $supplyCost, int $postage, int $discount): void
    {
        $this->expectException(OrderAmountTooLarge::class);

        $this->withOneLine($price, $cost, $supplyCost, $postage, $discount);
    }

    /**
     * @return iterable<string, array{int, int, int, int, int}>
     */
    public static function amountsOverTheStoredLimit(): iterable
    {
        yield 'subtotal' => [2_147_483_648, 0, 0, 0, 1];
        yield 'total raised by a negative discount' => [2_147_483_647, 0, 0, 0, -1];
        yield 'cost of goods' => [100, 2_147_483_648, 0, 0, 0];
        yield 'supplies cost' => [100, 0, 2_147_483_648, 0, 0];
        yield 'channel costs' => [100, 0, 0, 2_147_483_648, 0];
    }

    private function withOneLine(int $price, int $cost = 0, int $supplyCost = 0, int $postage = 0, int $discount = 0): RecordedFigures
    {
        $order = $this->createStub(Order::class);
        $item = new SellableItem(new Ulid(), null, 'Print', Money::cents($price), Money::zero(), null);
        $supply = new OrderSupply($order, new ItemKey(new Ulid(), null), $item, 1, Money::cents($supplyCost));
        $billing = new ChannelBilling(Money::cents($postage), [], null, null);

        return RecordedFigures::of([new OrderLine($order, $item, 1, Money::cents($cost))], [$supply], [new AppliedDiscount('Pack', Money::cents($discount))], Money::zero(), $billing);
    }

    private function recorded(ChannelBilling $billing): RecordedFigures
    {
        $order = $this->createStub(Order::class);
        $item = static fn (string $name, int $price): SellableItem => new SellableItem(new Ulid(), null, $name, Money::cents($price), Money::zero(), null);
        $lines = [
            new OrderLine($order, $item('Print', 2_000), 3, Money::cents(1_500)),
            new OrderLine($order, $item('Keychain', 2_000), 2, Money::cents(500)),
        ];
        $supplies = [new OrderSupply($order, new ItemKey(new Ulid(), null), $item('Sleeve', 0), 3, Money::cents(300))];

        return RecordedFigures::of($lines, $supplies, [new AppliedDiscount('Pack', Money::cents(1_000))], Money::zero(), $billing);
    }
}
