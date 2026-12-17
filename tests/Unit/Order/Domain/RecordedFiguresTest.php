<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order\Domain;

use App\Order\Domain\OrderFigures;
use App\Order\Domain\RecordedFigures;
use App\Shared\Domain\ChannelCostKind;
use App\Shared\Domain\ChannelRate;
use App\Shared\Domain\Money;
use App\Shared\Domain\OrderCharge;
use PHPUnit\Framework\TestCase;

final class RecordedFiguresTest extends TestCase
{
    public function testItCarriesTheComputedFiguresAndTheChannelCharges(): void
    {
        $rates = [new ChannelRate('Commission', ChannelCostKind::Percent, 200)];

        $figures = RecordedFigures::of($this->computed(), Money::cents(150), $rates, 'Frais SumUp', Money::cents(30));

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
        $figures = RecordedFigures::of($this->computed(), Money::cents(150), [new ChannelRate('Commission', ChannelCostKind::Percent, 200)], null, null);

        self::assertSame(9_000 - 2_000 - 300 - 330, $figures->profit()->amount());
    }

    public function testWithoutRatesNorFeesOnlyThePostageCosts(): void
    {
        $figures = RecordedFigures::of($this->computed(), Money::cents(150), [], null, null);

        self::assertSame([], $figures->channelCharges());
        self::assertSame(150, $figures->channelCosts()->amount());
    }

    private function computed(): OrderFigures
    {
        return new OrderFigures(Money::cents(10_000), Money::cents(1_000), Money::cents(9_000), Money::cents(2_000), Money::cents(300), []);
    }
}
