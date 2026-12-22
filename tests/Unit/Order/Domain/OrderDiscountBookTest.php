<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order\Domain;

use App\Order\Domain\OrderDiscountBook;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\CoveredUnits;
use App\Shared\Domain\Money;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class OrderDiscountBookTest extends TestCase
{
    public function testItTotalsItsDiscounts(): void
    {
        $book = new OrderDiscountBook([new AppliedDiscount('A', Money::cents(100)), new AppliedDiscount('B', Money::cents(50))]);

        self::assertSame(150, $book->total()->amount());
        self::assertSame(0, new OrderDiscountBook()->total()->amount());
    }

    public function testCoveringTakesTheCoversOfTheCalculatedDiscountsAndComparesByValue(): void
    {
        $rule = new Ulid();
        $product = new Ulid();
        $book = new OrderDiscountBook([new AppliedDiscount('Pack', Money::cents(200), $rule)]);
        $calculated = [new AppliedDiscount('Pack', Money::cents(200), $rule, null, [new CoveredUnits($product, null, 3)])];

        $covered = $book->covering($calculated);

        self::assertFalse($covered->sameAs($book));
        self::assertTrue($covered->sameAs($covered->covering($calculated)));
        self::assertTrue($book->sameAs(new OrderDiscountBook([new AppliedDiscount('Pack', Money::cents(200), Ulid::fromString((string) $rule))])));
        self::assertFalse($book->sameAs(new OrderDiscountBook()));
    }
}
