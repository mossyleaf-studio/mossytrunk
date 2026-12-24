<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order\Domain;

use App\Order\Domain\Exception\NegativePostage;
use App\Order\Domain\OrderBilling;
use App\Shared\Domain\ChannelCostKind;
use App\Shared\Domain\ChannelRate;
use App\Shared\Domain\Money;
use App\Tests\Support\DomainExceptions;
use PHPUnit\Framework\TestCase;

final class OrderBillingTest extends TestCase
{
    public function testAnImportCarriesTheShippingAndTheFeeLabelOfItsReceipt(): void
    {
        $billing = OrderBilling::opened([])->imported(Money::cents(450), 'Frais');

        self::assertSame([450, 0, 'Frais'], [$billing->shipping()->amount(), $billing->postage()->amount(), $billing->on(null)->feeLabel]);
    }

    public function testPostageIsReplacedAndNeverNegative(): void
    {
        $billing = OrderBilling::opened([])->stamped(Money::cents(150))->stamped(Money::cents(90));

        self::assertSame(90, $billing->postage()->amount());
        DomainExceptions::assertThrown(new NegativePostage(), static fn () => $billing->stamped(Money::cents(-1)));
    }

    public function testMergingAddsPostageAndShippingKeepsTheFirstLabelAndTakesTheGivenRates(): void
    {
        $rates = [new ChannelRate('Commission', ChannelCostKind::Fixed, 35)];
        $first = OrderBilling::opened([])->imported(Money::cents(100), 'Frais')->stamped(Money::cents(10));
        $second = OrderBilling::opened([])->imported(Money::cents(200), 'Autres frais')->stamped(Money::cents(20));
        $unlabelled = OrderBilling::opened([])->stamped(Money::cents(5));

        $merged = $first->combined($second, $rates);
        $labelled = $unlabelled->combined($second, []);

        self::assertSame([300, 30, 'Frais', $rates], [$merged->shipping()->amount(), $merged->postage()->amount(), $merged->on(null)->feeLabel, $merged->on(null)->rates]);
        self::assertSame('Autres frais', $labelled->on(null)->feeLabel);
    }
}
