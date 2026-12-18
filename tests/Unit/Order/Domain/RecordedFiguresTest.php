<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order\Domain;

use App\Order\Domain\ChannelBilling;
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
