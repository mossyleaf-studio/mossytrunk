<?php

declare(strict_types=1);

namespace App\Tests\Unit\Stock\Domain;

use App\Product\Domain\Product;
use App\Shared\Domain\Money;
use App\Stock\Domain\AbsorbedLots;
use App\Stock\Domain\LotOrigin;
use App\Stock\Domain\StockItem;
use App\Stock\Domain\StockLot;
use App\Stock\Domain\StockLots;
use App\Tests\Support\Costs;
use App\Tests\Support\TestMoment;
use App\Tests\Support\TestProductType;
use App\Tests\Support\TestWorkspace;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class AbsorbedLotsTest extends TestCase
{
    private StockItem $item;
    private StockLots $lots;

    protected function setUp(): void
    {
        $this->item = StockItem::open(Costs::bought(Product::create(TestWorkspace::get(), 'STK', 'Sticker', Money::cents(400), TestProductType::get(), TestMoment::get()), 90), null);
        $this->lots = new StockLots(new ArrayCollection());
    }

    public function testLotsAreAddedAsCopiesAndThoseOfAnOrderAlreadyHeldJoinIntoOne(): void
    {
        $order = new Ulid();
        $this->lots->add($this->lot(3, 3, 300, '2026-02-01', $order));

        new AbsorbedLots($this->lots, $this->item)->add([$this->lot(1, 1, 50, '2026-01-02', null, LotOrigin::Purchase), $this->lot(2, 1, 400, '2026-01-01', $order)]);

        $joined = $this->lots->lotFrom($order);
        self::assertSame([5, 4, 700], [$joined?->quantity(), $joined?->remaining(), $joined?->totalCost()->amount()]);
        self::assertCount(2, $this->lots->sorted());

        $lot = $this->lot(3, 3, 300, '2026-02-01', null, LotOrigin::Purchase);
        $other = new StockLots(new ArrayCollection());

        new AbsorbedLots($other, $this->item)->add([$lot]);

        self::assertSame([3, 300], [$other->sorted()[0]->quantity(), $other->sorted()[0]->totalCost()->amount()]);
        self::assertNotSame($lot, $other->sorted()[0]);
    }

    public function testTheJoinedLotKeepsTheEarliestMomentItWasReceivedWith(): void
    {
        $order = new Ulid();
        $earlier = $this->lot(3, 3, 300, '2026-02-01', $order);
        $later = $this->lot(2, 2, 400, '2026-01-01', $order);

        $this->lots->add($later);
        new AbsorbedLots($this->lots, $this->item)->add([$earlier]);
        self::assertTrue($this->lots->lotFrom($order)?->receivedWith()->equals($earlier->receivedWith()) ?? false);

        $this->lots = new StockLots(new ArrayCollection());
        $this->lots->add($earlier);
        new AbsorbedLots($this->lots, $this->item)->add([$later]);
        self::assertTrue($this->lots->lotFrom($order)?->receivedWith()->equals($earlier->receivedWith()) ?? false);
    }

    private function lot(int $quantity, int $remaining, int $cents, string $date, ?Ulid $sourceId, LotOrigin $origin = LotOrigin::SupplierOrder): StockLot
    {
        return StockLot::received($this->item, $quantity, $remaining, Money::cents($cents), new \DateTimeImmutable($date), $origin, $sourceId);
    }
}
