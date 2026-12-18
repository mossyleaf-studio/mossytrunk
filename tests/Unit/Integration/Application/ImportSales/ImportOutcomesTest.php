<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration\Application\ImportSales;

use App\Integration\Application\ExternalSale;
use App\Integration\Application\ImportSales\ImportOutcomes;
use App\Integration\Application\ImportSales\SaleOutcome;
use App\Shared\Domain\Money;
use App\Tests\Support\ExternalSales;
use PHPUnit\Framework\TestCase;

final class ImportOutcomesTest extends TestCase
{
    public function testCountsEachOutcome(): void
    {
        $outcomes = $this->outcomes();

        self::assertSame([2, 2, 1, 0], [
            $outcomes->count(SaleOutcome::Imported),
            $outcomes->count(SaleOutcome::WithoutEvent),
            $outcomes->count(SaleOutcome::WaitingForItems),
            $outcomes->count(SaleOutcome::WithoutItems),
        ]);
    }

    public function testListsEachDateWithoutEventOnceInOrder(): void
    {
        self::assertSame(['2030-03-14'], $this->outcomes()->datesWithoutEvent());
    }

    public function testTheOldestWaitingSaleIsTheOldestOneWithoutEventOrItems(): void
    {
        self::assertEquals(new \DateTimeImmutable('2030-03-09T10:00:00Z'), $this->outcomes()->oldestWaiting());
        self::assertNull((new ImportOutcomes([], []))->oldestWaiting());
    }

    private function outcomes(): ImportOutcomes
    {
        $sale = static fn (string $code, string $at): ExternalSale => ExternalSales::sumUp($code, new \DateTimeImmutable($at), Money::cents(100), []);

        return new ImportOutcomes(
            [
                'A' => $sale('A', '2030-03-08T10:00:00Z'),
                'B' => $sale('B', '2030-03-14T10:00:00Z'),
                'C' => $sale('C', '2030-03-14T15:00:00Z'),
                'D' => $sale('D', '2030-03-09T10:00:00Z'),
                'E' => $sale('E', '2030-03-10T10:00:00Z'),
            ],
            [
                'A' => SaleOutcome::Imported,
                'B' => SaleOutcome::WithoutEvent,
                'C' => SaleOutcome::WithoutEvent,
                'D' => SaleOutcome::WaitingForItems,
                'E' => SaleOutcome::Imported,
            ],
        );
    }
}
