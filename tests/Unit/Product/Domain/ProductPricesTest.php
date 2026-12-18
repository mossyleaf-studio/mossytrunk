<?php

declare(strict_types=1);

namespace App\Tests\Unit\Product\Domain;

use App\Product\Domain\Exception\LastPriceKept;
use App\Product\Domain\Exception\PriceDatedInTheFuture;
use App\Product\Domain\Exception\SupplyIsNotSold;
use App\Product\Domain\Product;
use App\Product\Domain\ProductPrices;
use App\Product\Domain\SellingPriceChange;
use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Money;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class ProductPricesTest extends TestCase
{
    private const string NOW = '2026-06-10 12:00:00';

    public function testTheFirstPriceOpensTheHistory(): void
    {
        $prices = $this->prices(Money::zero());

        self::assertSame(1_500, $prices->first(Money::cents(1_500), new \DateTimeImmutable())->amount());
        self::assertSame([1_500], $this->amounts($prices));
    }

    public function testAFreeFirstPriceStillOpensTheHistory(): void
    {
        $prices = $this->prices(Money::zero());

        self::assertTrue($prices->first(Money::zero(), new \DateTimeImmutable())->isZero());
        self::assertSame([0], $this->amounts($prices));
    }

    public function testRepricingToTheCurrentPriceAddsNoChange(): void
    {
        $prices = $this->prices(Money::cents(1_500), history: [[1_500, '2026-01-01']]);

        self::assertSame(1_500, $prices->reprice(Money::cents(1_500), new \DateTimeImmutable())->amount());
        self::assertSame([1_500], $this->amounts($prices));
        self::assertSame(1_700, $prices->reprice(Money::cents(1_700), new \DateTimeImmutable())->amount());
        self::assertSame([1_500, 1_700], $this->amounts($prices));
    }

    public function testAChannelPriceBeatsTheDatedPriceWhichBeatsTheCurrentOne(): void
    {
        $prices = $this->prices(Money::cents(1_700), history: [[1_000, '2026-01-01'], [1_700, '2026-05-01']]);
        $etsy = new Ulid();
        $prices->setOn($etsy, Money::cents(2_000), $this->at(self::NOW));

        self::assertSame(2_000, $prices->on($etsy, $this->at('2026-02-01'))->amount());
        self::assertSame(1_000, $prices->on(null, $this->at('2026-02-01'))->amount());
        self::assertSame(1_700, $prices->on(new Ulid())->amount());
        self::assertSame(1_700, $prices->on(null)->amount());
    }

    public function testRecordingAndAmendingFollowTheLatestChange(): void
    {
        $prices = $this->prices(Money::cents(1_000), history: [[1_000, '2026-01-01']]);

        self::assertSame(1_400, $prices->record(Money::cents(1_400), $this->at('2026-03-01'), $this->at(self::NOW))->amount());
        $change = $prices->history()[1];
        self::assertSame(1_100, $prices->amend($change->id(), Money::cents(1_100), $this->at('2026-04-01'), $this->at(self::NOW))->amount());
        self::assertSame(1_000, $prices->forget($change->id())->amount());
    }

    public function testPricesRecordedInTheSameSecondKeepTheirRecordingOrderAfterAReload(): void
    {
        $prices = $this->prices(Money::cents(1_000), history: [[1_000, '2026-01-01']]);
        $prices->record(Money::cents(1_200), $this->at('2026-03-01 10:00:00'), $this->at(self::NOW));
        $prices->record(Money::cents(1_400), $this->at('2026-03-01 10:00:00'), $this->at(self::NOW));

        $reloaded = new ProductPrices(
            Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), TestProductType::get(), TestMoment::get()),
            new ArrayCollection(array_reverse($prices->history())),
            new ArrayCollection(),
            Money::cents(1_400),
            static function (Money $price): void {
            },
        );

        self::assertSame([1_000, 1_200, 1_400], $this->amounts($reloaded));
        self::assertSame(1_400, $reloaded->forget($reloaded->history()[0]->id())->amount());
    }

    public function testEveryChangeOfTheLatestPriceIsHandedToTheOwner(): void
    {
        $kept = [];
        $product = Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_000), TestProductType::get(), TestMoment::get());
        $prices = new ProductPrices($product, new ArrayCollection(), new ArrayCollection(), Money::cents(1_000), static function (Money $price) use (&$kept): void {
            $kept[] = $price->amount();
        });

        $prices->first(Money::cents(1_000), TestMoment::get());
        $prices->reprice(Money::cents(1_000), TestMoment::get());
        $prices->reprice(Money::cents(1_200), TestMoment::get());
        $prices->record(Money::cents(1_300), $this->at('2026-03-01'), $this->at(self::NOW));

        self::assertSame([1_000, 1_200, 1_300], $kept);
    }

    public function testSettingThePriceOnNoChannelRepricesTheProduct(): void
    {
        $prices = $this->prices(Money::cents(1_000), history: [[1_000, '2026-01-01']]);

        $prices->setOn(null, Money::cents(1_100), $this->at(self::NOW));

        self::assertSame([1_000, 1_100], $this->amounts($prices));
        self::assertSame([], $prices->channelPrices());
    }

    public function testASupplyIsNeverSoldNorGivenAChannelPrice(): void
    {
        $supply = Product::supply(TestWorkspace::get(), 'SUP-1', 'Pochette', TestProductType::get(), TestMoment::get());
        $prices = $supply->prices();

        $this->expectException(SupplyIsNotSold::class);
        $prices->setOn(new Ulid(), Money::zero(), TestMoment::get());
    }

    public function testTheLastChangeIsKept(): void
    {
        $prices = $this->prices(Money::cents(1_000), history: [[1_000, '2026-01-01']]);

        $this->expectException(LastPriceKept::class);
        $prices->forget($prices->history()[0]->id());
    }

    public function testAnUnknownChangeIsNotFound(): void
    {
        $prices = $this->prices(Money::cents(1_000), history: [[1_000, '2026-01-01']]);

        $this->expectException(NotFound::class);
        $prices->amend(new Ulid(), Money::cents(1_100), $this->at('2026-02-01'), $this->at(self::NOW));
    }

    public function testAPriceCannotBeDatedInTheFutureOrNegative(): void
    {
        $prices = $this->prices(Money::cents(1_000), history: [[1_000, '2026-01-01']]);

        try {
            $prices->record(Money::cents(1_100), $this->at('2026-07-01'), $this->at(self::NOW));
            self::fail('A future price must be refused.');
        } catch (PriceDatedInTheFuture) {
        }

        $this->expectException(NegativeAmount::class);
        $prices->record(Money::cents(-1), $this->at('2026-02-01'), $this->at(self::NOW));
    }

    public function testASupplyOnlyKeepsAZeroPrice(): void
    {
        $supply = Product::supply(TestWorkspace::get(), 'SUP-1', 'Pochette', TestProductType::get(), TestMoment::get());
        $prices = new ProductPrices($supply, new ArrayCollection(), new ArrayCollection(), Money::zero(), static function (Money $price): void {
        });

        $this->expectException(SupplyIsNotSold::class);
        $prices->reprice(Money::cents(100), new \DateTimeImmutable());
    }

    /**
     * @param list<array{int, string}> $history
     */
    private function prices(Money $current, array $history = []): ProductPrices
    {
        $product = Product::create(TestWorkspace::get(), 'PRI-FOR', 'Forêt', Money::cents(1_500), TestProductType::get(), TestMoment::get());
        $changes = new ArrayCollection(array_map(
            fn (array $row): SellingPriceChange => new SellingPriceChange($product, Money::cents($row[0]), $this->at($row[1])),
            $history,
        ));

        return new ProductPrices($product, $changes, new ArrayCollection(), $current, static function (Money $price): void {
        });
    }

    /**
     * @return list<int>
     */
    private function amounts(ProductPrices $prices): array
    {
        return array_map(static fn (SellingPriceChange $change): int => $change->price()->amount(), $prices->history());
    }

    private function at(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }
}
