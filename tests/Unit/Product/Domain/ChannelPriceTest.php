<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Domain;

use App\Product\Domain\Product;
use App\Sales\Domain\SalesChannel;
use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Domain\Money;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class ChannelPriceTest extends TestCase
{
    public function testAChannelFollowsTheSellingPriceUntilItGetsItsOwn(): void
    {
        $product = $this->product();
        $etsy = SalesChannel::open(TestWorkspace::get(), 'Etsy', TestMoment::get(), service: 'etsy')->id();

        self::assertSame(1_500, $product->prices()->on($etsy)->amount());

        $product->prices()->setOn($etsy, Money::cents(1_800), TestMoment::get());
        $product->prices()->reprice(Money::cents(1_600), TestMoment::get());
        self::assertSame([1_800, 1_600, 1_600], [$product->prices()->on($etsy)->amount(), $product->prices()->on(null)->amount(), $product->sellingPrice()->amount()]);

        $product->prices()->setOn($etsy, Money::cents(1_900), TestMoment::get());
        self::assertCount(1, $product->prices()->channelPrices());
        self::assertSame(1_900, $product->prices()->on($etsy)->amount());

        $product->prices()->followCurrentOn($etsy);
        self::assertSame([], $product->prices()->channelPrices());
        self::assertSame(1_600, $product->prices()->on($etsy)->amount());
    }

    public function testTheChannelPriceIsTheListedPriceOfItsSales(): void
    {
        $product = $this->product(['A4']);
        $etsy = SalesChannel::open(TestWorkspace::get(), 'Etsy', TestMoment::get())->id();
        $product->prices()->setOn($etsy, Money::cents(2_000), TestMoment::get());

        $item = $product->prices()->sellableOn($etsy, 'a4');

        self::assertSame(['A4', 2_000], [$item->variant, $item->sellingPrice->amount()]);
        self::assertSame(1_500, $product->prices()->sellableOn(null, 'A4')->sellingPrice->amount());
    }

    public function testTheMainChannelPriceIsTheSellingPrice(): void
    {
        $product = $this->product();
        $markets = SalesChannel::main(TestWorkspace::get(), 'Marchés', TestMoment::get());

        $product->prices()->setOn(null, Money::cents(1_700), TestMoment::get());

        self::assertSame([1_700, 1_700], [$product->sellingPrice()->amount(), $product->prices()->on($markets->id())->amount()]);
        self::assertSame([], $product->prices()->channelPrices());
    }

    public function testAPriceOnOneChannelIsNotReadOnAnother(): void
    {
        $product = $this->product();
        $etsy = new Ulid();

        $product->prices()->setOn($etsy, Money::cents(1_800), TestMoment::get());

        self::assertSame([1_800, 1_500], [$product->prices()->on($etsy)->amount(), $product->prices()->on(new Ulid())->amount()]);
    }

    public function testAChannelPriceIsNeverNegative(): void
    {
        $this->expectException(NegativeAmount::class);

        $this->product()->prices()->setOn(SalesChannel::open(TestWorkspace::get(), 'Etsy', TestMoment::get())->id(), Money::cents(-1), TestMoment::get());
    }

    /**
     * @param list<string> $variants
     */
    private function product(array $variants = []): Product
    {
        return Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), TestProductType::get(), TestMoment::get(), $variants);
    }
}
