<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\DiscountAction;
use App\Shared\Domain\Exception\InvalidPercentage;
use App\Shared\Domain\Exception\NonPositiveAmount;
use App\Shared\Domain\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DiscountActionTest extends TestCase
{
    public function testFixedPriceSavesTheDifferenceWithTheRegularPrice(): void
    {
        self::assertSame(1_900, DiscountAction::fixedPrice(Money::cents(1_500))->saving(Money::cents(3_400))->amount());
        self::assertTrue(DiscountAction::fixedPrice(Money::cents(1_500))->saving(Money::cents(1_000))->isNegative());
    }

    public function testValueMustBePositive(): void
    {
        $this->expectException(NonPositiveAmount::class);

        DiscountAction::fixedPrice(Money::zero());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function percentagesOutOfBounds(): iterable
    {
        yield 'zero' => [0];
        yield 'above one hundred' => [10_001];
    }

    #[DataProvider('percentagesOutOfBounds')]
    public function testPercentageIsMoreThanZeroAndAtMostOneHundred(int $basisPoints): void
    {
        $this->expectException(InvalidPercentage::class);

        DiscountAction::percentOff($basisPoints);
    }
}
