<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Domain;

use App\Product\Domain\Product;
use App\Sales\Domain\SalesChannel;
use App\Shared\Domain\Exception\InvalidMoney;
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

        self::assertSame(1_500, $product->priceOn($etsy)->amount());

        $product->setPriceOn($etsy, Money::cents(1_800), TestMoment::get());
        $product->reprice(Money::cents(1_600), TestMoment::get());
        self::assertSame([1_800, 1_600, 1_600], [$product->priceOn($etsy)->amount(), $product->priceOn(null)->amount(), $product->sellingPrice()->amount()]);

        $product->setPriceOn($etsy, Money::cents(1_900), TestMoment::get());
        self::assertCount(1, $product->channelPrices());
        self::assertSame(1_900, $product->priceOn($etsy)->amount());

        $product->followSellingPriceOn($etsy);
        self::assertSame([], $product->channelPrices());
        self::assertSame(1_600, $product->priceOn($etsy)->amount());
    }

    public function testTheChannelPriceIsTheListedPriceOfItsSales(): void
    {
        $product = $this->product(['A4']);
        $etsy = SalesChannel::open(TestWorkspace::get(), 'Etsy', TestMoment::get())->id();
        $product->setPriceOn($etsy, Money::cents(2_000), TestMoment::get());

        $item = $product->sellableOn($etsy, 'a4');

        self::assertSame(['A4', 2_000], [$item->variant, $item->sellingPrice->amount()]);
        self::assertSame(1_500, $product->sellableOn(null, 'A4')->sellingPrice->amount());
    }

    public function testTheMainChannelPriceIsTheSellingPrice(): void
    {
        $product = $this->product();
        $markets = SalesChannel::main(TestWorkspace::get(), 'Marchés', TestMoment::get());

        $product->setPriceOn(null, Money::cents(1_700), TestMoment::get());

        self::assertSame([1_700, 1_700], [$product->sellingPrice()->amount(), $product->priceOn($markets->id())->amount()]);
        self::assertSame([], $product->channelPrices());
    }

    public function testAPriceOnOneChannelIsNotReadOnAnother(): void
    {
        $product = $this->product();
        $etsy = new Ulid();

        $product->setPriceOn($etsy, Money::cents(1_800), TestMoment::get());

        self::assertSame([1_800, 1_500], [$product->priceOn($etsy)->amount(), $product->priceOn(new Ulid())->amount()]);
    }

    public function testAChannelPriceIsNeverNegative(): void
    {
        $this->expectException(InvalidMoney::class);

        $this->product()->setPriceOn(SalesChannel::open(TestWorkspace::get(), 'Etsy', TestMoment::get())->id(), Money::cents(-1), TestMoment::get());
    }

    /**
     * @param list<string> $variants
     */
    private function product(array $variants = []): Product
    {
        return Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), TestProductType::get(), TestMoment::get(), $variants);
    }
}
