<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock\Application;

use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\RequestedLine;
use App\Reporting\Application\GetEventReport\GetEventReportHandler;
use App\Stock\Application\DismissDiscrepancy\DismissDiscrepancyHandler;
use App\Stock\Application\GetStockSheet\GetStockSheetHandler;
use App\Stock\Application\TakeStockCheck\CountedItem;
use App\Stock\Application\TakeStockCheck\TakeStockCheck;
use App\Stock\Application\TakeStockCheck\TakeStockCheckHandler;
use App\Tests\Support\SellsFromStock;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class StockCheckUseCasesTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use SellsFromStock;

    public function testAStockCheckFlagsMissingUnitsUntilTheMissingOrderIsAdded(): void
    {
        $this->restock($this->sticker, null, 10, 1_000);
        $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 2)]);

        $checkId = (string) self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 5)]));
        $this->clear();

        $check = $this->checks()[0];
        self::assertSame(3, $check->unexplainedUnits);
        self::assertSame(1_200, $check->missedSales);
        self::assertSame(5, $this->product($this->sticker)->onHand);
        self::assertSame(3, $this->event()->unexplainedUnits);

        $late = $this->place('2026-07-11 18:00', [new RequestedLine($this->sticker, null, 2)]);
        $this->clear();

        self::assertSame(5, $this->product($this->sticker)->onHand, 'the check already removed those units');
        self::assertSame(200, self::getContainer()->get(GetOrderHandler::class)((string) $late->id())->costOfGoods);
        self::assertSame(1, $this->checks()[0]->unexplainedUnits);

        self::getContainer()->get(DismissDiscrepancyHandler::class)($checkId, $this->checks()[0]->lines[0]['id']);
        $this->clear();

        self::assertSame(0, $this->event()->unexplainedUnits);
        self::assertTrue($this->checks()[0]->lines[0]['dismissed']);
    }

    public function testInventoriesComeNewestFirstAlsoWithinTheSameSecond(): void
    {
        $clock = self::mockTime('2026-07-12 19:00');
        $take = self::getContainer()->get(TakeStockCheckHandler::class);
        $first = (string) $take(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 0)]));
        $second = (string) $take(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 0)]));
        $clock->sleep(1);
        $third = (string) $take(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 0)]));
        $this->clear();

        self::assertSame([$third, $second, $first], array_column($this->checks(), 'id'));
    }

    public function testAnOrderExplainsTheNewestGapFirstAlsoWithinTheSameSecond(): void
    {
        self::mockTime('2026-07-12 19:00');
        $this->restock($this->sticker, null, 10, 1_000);
        $take = self::getContainer()->get(TakeStockCheckHandler::class);
        $take(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 7)]));
        $take(new TakeStockCheck($this->eventId, [new CountedItem($this->sticker, null, 5)]));
        $this->place('2026-07-11 18:00', [new RequestedLine($this->sticker, null, 1)]);
        $this->clear();

        self::assertSame([1, 3], array_column($this->checks(), 'unexplainedUnits'));
    }

    public function testSuppliesMissingAtTheInventoryAreConsumedByTheEvent(): void
    {
        $flyer = $this->flyer();
        $this->restock($flyer, null, 100, 1_000);
        $this->restock($this->sticker, null, 10, 1_000);
        $this->place('2026-07-10 15:00', [new RequestedLine($this->sticker, null, 2)]);

        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->eventId, [new CountedItem($flyer, null, 70), new CountedItem($this->sticker, null, 8)]));
        $this->clear();

        $line = array_values(array_filter($this->checks()[0]->lines, static fn (array $line): bool => $line['supply']))[0];
        self::assertSame([0, 30, 300], [$line['unexplained'], $line['consumed'], $line['consumedCost']]);
        self::assertSame(0, $this->event()->unexplainedUnits);
        $report = self::getContainer()->get(GetEventReportHandler::class)($this->eventId);
        self::assertSame(300, $report->total['consumedSupplies']);
        self::assertSame($report->total['turnover'] - $report->total['costOfGoods'] - 300 - $report->total['urssaf'], $report->total['result']);
        self::assertSame($report->total['result'], $this->event()->result);
    }

    public function testStockSheetListsEverySellableItemWithWhatTheEventSold(): void
    {
        $this->restock($this->tshirt, 'S', 4, 3_600);
        $this->place('2026-07-10 15:00', [new RequestedLine($this->tshirt, 'S', 1)]);

        $sheet = self::getContainer()->get(GetStockSheetHandler::class)($this->eventId);

        $small = array_values(array_filter($sheet, static fn ($line): bool => 'S' === $line->variant))[0];
        self::assertSame(3, $small->onHand);
        self::assertSame(1, $small->soldAtEvent);
        self::assertSame(['Sticker', 'T-shirt — S', 'T-shirt — M'], array_map(static fn ($line): string => $line->label, $sheet));
    }
}
