<?php

declare(strict_types=1);

namespace App\Tests\Unit\Reporting\Domain\Analysis;

use App\Reporting\Domain\Analysis\Arrival;
use App\Reporting\Domain\ReportedStock;
use App\Shared\Domain\Money;
use App\Tests\Support\Reported;
use PHPUnit\Framework\TestCase;

final class ArrivalTest extends TestCase
{
    public function testStockTypedAfterTheFirstSaleArrivesOnTheFirstSale(): void
    {
        $sticker = Reported::product([Reported::stock(receivedAt: '2026-08-01T10:00:00+02:00')]);

        $arrival = Arrival::of($sticker, '2026-07-09');

        self::assertSame('2026-07-09', $arrival?->day);
    }

    public function testALotReceivedLateInTheEveningArrivesOnItsParisDay(): void
    {
        $sticker = Reported::product([Reported::stock(receivedAt: '2026-07-02T00:00:00+02:00'), Reported::stock(receivedAt: '2026-06-30T22:30:00+00:00')]);

        $arrival = Arrival::of($sticker, '2026-07-09');

        self::assertSame('2026-07-01', $arrival?->day);
        self::assertTrue($arrival->isBy('2026-07-01'));
        self::assertFalse($arrival->isBy('2026-06-30'));
    }

    public function testSuppliesArchivedProductsAndProductsNeverStockedNorSoldAreLeftOut(): void
    {
        $stock = [Reported::stock(receivedAt: '2026-07-01')];

        self::assertNull(Arrival::of(Reported::product(), null));
        self::assertNull(Arrival::of(Reported::product([new ReportedStock(true, 0, Money::zero(), null, Money::zero())]), null));
        self::assertNull(Arrival::of(Reported::product($stock, supply: true), '2026-07-09'));
        self::assertNull(Arrival::of(Reported::product($stock, archived: true), '2026-07-09'));
    }
}
