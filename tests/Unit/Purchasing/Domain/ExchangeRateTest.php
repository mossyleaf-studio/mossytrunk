<?php

declare(strict_types=1);

namespace App\Tests\Unit\Purchasing\Domain;

use App\Purchasing\Domain\Currency;
use App\Purchasing\Domain\Exception\NonPositiveExchangeRate;
use App\Purchasing\Domain\ExchangeRate;
use App\Shared\Domain\Money;
use PHPUnit\Framework\TestCase;

final class ExchangeRateTest extends TestCase
{
    public function testTheEuroIsAtParWhateverRateIsGiven(): void
    {
        $rate = ExchangeRate::of(Currency::Euro, 3);

        self::assertSame([Currency::Euro, ExchangeRate::PAR, 1.0], [$rate->currency(), $rate->micros(), $rate->rate()]);
        self::assertTrue($rate->equals(ExchangeRate::euro()));
    }

    public function testAForeignAmountIsConvertedToEuros(): void
    {
        $rate = ExchangeRate::of(Currency::Dollar, 900_000);

        self::assertSame(0.9, $rate->rate());
        self::assertSame(900, $rate->inEuros(Money::cents(1_000))->amount());
        self::assertFalse($rate->equals(ExchangeRate::of(Currency::Dollar, 950_000)));
    }

    public function testTheSmallestForeignRateIsOneMillionthOfAnEuro(): void
    {
        $rate = ExchangeRate::of(Currency::Dollar, 1);

        self::assertSame(1, $rate->micros());
        self::assertSame(1, $rate->inEuros(Money::cents(1_000_000))->amount());
    }

    public function testAForeignRateMustBePositive(): void
    {
        $this->expectException(NonPositiveExchangeRate::class);

        ExchangeRate::of(Currency::Dollar, 0);
    }
}
