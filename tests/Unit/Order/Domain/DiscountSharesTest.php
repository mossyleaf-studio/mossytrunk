<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order\Domain;

use App\Order\Domain\Basket;
use App\Order\Domain\DiscountShares;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderLine;
use App\Product\Domain\Product;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\CoveredUnits;
use App\Shared\Domain\Money;
use App\Tests\Support\Recorded;
use App\Tests\Support\TestCategory;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class DiscountSharesTest extends TestCase
{
    private Product $sticker;
    private Product $tshirt;

    protected function setUp(): void
    {
        $this->sticker = Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestCategory::get(), TestMoment::get());
        $this->tshirt = Product::create(TestWorkspace::get(), 'TS', 'T-shirt', Money::cents(2_000), TestCategory::get(), TestMoment::get());
    }

    public function testADiscountSharedByAllDoesNotStopTheNextOnesFromBeingShared(): void
    {
        $lines = $this->lines([new OrderedItem($this->sticker->sellable(null), 3), new OrderedItem($this->tshirt->sellable(null), 1)]);
        $discounts = [
            new AppliedDiscount('Geste', Money::cents(200)),
            new AppliedDiscount('3 stickers', Money::cents(300), new Ulid(), covers: [new CoveredUnits($this->sticker->id(), null, 3)]),
        ];

        self::assertSame([375, 125], self::amounts(DiscountShares::of($discounts, $lines)));
    }

    public function testALineNeverCarriesMoreThanItsPriceAndTheExcessGoesToTheOthers(): void
    {
        $lines = $this->lines([new OrderedItem($this->sticker->sellable(null), 3), new OrderedItem($this->tshirt->sellable(null), 1)]);
        $stickers = new AppliedDiscount('3 stickers', Money::cents(1_000), new Ulid(), covers: [new CoveredUnits($this->sticker->id(), null, 3)]);

        self::assertSame([1_200, 1_000], self::amounts(DiscountShares::of([$stickers, new AppliedDiscount('Cadeau', Money::cents(1_200))], $lines)));
        self::assertSame([1_200, 2_000], self::amounts(DiscountShares::of([$stickers, new AppliedDiscount('Cadeau', Money::cents(5_000))], $lines)));
    }

    public function testDiscountsBeyondWhatTheLinesCanTakeAreReducedFromTheLastOne(): void
    {
        $lines = $this->lines([new OrderedItem($this->sticker->sellable(null), 3), new OrderedItem($this->tshirt->sellable(null), 1)]);
        $stickers = new AppliedDiscount('3 stickers', Money::cents(1_000), new Ulid(), covers: [new CoveredUnits($this->sticker->id(), null, 3)]);

        $reduced = DiscountShares::onto($lines, [$stickers, new AppliedDiscount('Cadeau', Money::cents(5_000)), new AppliedDiscount('Geste', Money::cents(300))]);

        self::assertSame([1_000, 2_200, 0], array_map(static fn (AppliedDiscount $discount): int => $discount->amount->amount(), $reduced));
        self::assertSame($stickers, $reduced[0]);
        self::assertSame([1_200, 2_000], array_map(static fn (OrderLine $line): int => Recorded::discountOf($line)->amount(), $lines));
        self::assertSame(['3 stickers', 'Cadeau', 'Geste'], array_map(static fn (AppliedDiscount $discount): string => $discount->label, $reduced));
    }

    public function testTwoCoversOfTheSameItemNeverCoverMoreUnitsThanTheLineHolds(): void
    {
        $lines = $this->lines([new OrderedItem($this->sticker->sellable(null), 3), new OrderedItem($this->tshirt->sellable(null), 1)]);
        $discount = new AppliedDiscount('Pack', Money::cents(320), new Ulid(), covers: [
            new CoveredUnits($this->sticker->id(), null, 2),
            new CoveredUnits($this->sticker->id(), null, 2),
            new CoveredUnits($this->tshirt->id(), null, 1),
        ]);

        self::assertSame([120, 200], self::amounts(DiscountShares::of([$discount], $lines)));
    }

    public function testACoverSpreadOverSeveralLinesOfTheSameItemIsUsedUpLineAfterLine(): void
    {
        $lines = $this->lines([
            new OrderedItem($this->sticker->sellable(null), 2),
            new OrderedItem($this->sticker->sellable(null)->at(Money::cents(300)), 2),
        ]);
        $discount = new AppliedDiscount('3 stickers', Money::cents(110), new Ulid(), covers: [new CoveredUnits($this->sticker->id(), null, 3)]);

        self::assertSame([80, 30], self::amounts(DiscountShares::of([$discount], $lines)));
    }

    /**
     * @param list<OrderedItem> $items
     *
     * @return list<OrderLine>
     */
    private function lines(array $items): array
    {
        return Order::placeOn('CMD-1', new Ulid(), TestWorkspace::get(), new \DateTimeImmutable('2026-07-10'), new Basket($items), [])->lines();
    }

    /**
     * @param list<Money> $shares
     *
     * @return list<int>
     */
    private static function amounts(array $shares): array
    {
        return array_map(static fn (Money $share): int => $share->amount(), $shares);
    }
}
