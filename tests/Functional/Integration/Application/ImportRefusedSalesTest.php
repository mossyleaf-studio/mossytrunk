<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Application;

use App\Integration\Application\ExternalLine;
use App\Integration\Application\ExternalSale;
use App\Integration\Application\ImportSales\RefusedSale;
use App\Integration\Infrastructure\Connector\SumUp\FakeSumUpGateway;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Shared\Domain\Money;
use App\Tests\Support\ExternalSales;
use App\Tests\Support\ImportsSumUpSales;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ImportRefusedSalesTest extends KernelTestCase
{
    use ImportsSumUpSales;

    public function testARefusedSaleIsReportedAndLeavesNothingWhileTheOthersAreImported(): void
    {
        $this->scheduleEvent('Salon d’hiver', '2030-01-10', '2030-01-11');
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $refused = self::sale('REFUSED', '2030-01-10 10:00', -100, 'Broche', 'Pince');
        $this->willSell(self::sale('FIRST', '2030-03-14 10:00', 0, 'Badge'), $refused, self::sale('LAST', '2030-03-14 12:00', 0, 'Broche'));

        $report = $this->import();

        self::assertSame(['REFUSED'], array_map(static fn (RefusedSale $sale): string => $sale->reference, $report->refused));
        self::assertSame([2, 2, ['REFUSED']], [$report->ordersImported, $report->productsCreated, $report->leftOut]);
        self::assertSame(0, $report->itemsToLink);
        self::assertEqualsCanonicalizing(['Badge', 'Broche'], array_column(self::getContainer()->get(ListProductsHandler::class)(), 'name'));
        $this->willSell(self::sale('FIRST', '2030-03-14 10:00', 0, 'Badge'), self::sale('REFUSED', '2030-01-10 10:00', 0, 'Broche', 'Pince'), self::sale('LAST', '2030-03-14 12:00', 0, 'Broche'));
        $retried = $this->import();

        self::assertSame([1, 1, []], [$retried->ordersImported, $retried->productsCreated, $retried->refused]);
        self::assertCount(3, self::ordersBySale());
        self::assertCount(3, self::getContainer()->get(ListProductsHandler::class)());
    }

    public function testEveryRefusedSaleIsReportedOldestFirstAndTheRequestSucceeds(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $this->willSell(self::sale('LATE', '2030-03-14 12:00', -1, 'Badge'), self::sale('EARLY', '2030-03-14 10:00', -1, 'Broche'));

        $report = $this->import();

        self::assertSame(['EARLY', 'LATE'], array_map(static fn (RefusedSale $sale): string => $sale->reference, $report->refused));
        self::assertSame([0, 0, 0], [$report->ordersImported, $report->productsCreated, $report->itemsToLink]);
        self::assertSame([], self::getContainer()->get(ListProductsHandler::class)());
    }

    public function testAFeeRefusedOnAnImportedSaleDoesNotStopTheOthers(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $at = new \DateTimeImmutable('2030-03-14 10:00');
        $lines = [new ExternalLine('badge', 'Badge', Money::cents(500), 1)];
        $this->willSell(ExternalSales::sumUp('WRONG', $at, Money::cents(500), $lines), ExternalSales::sumUp('RIGHT', $at, Money::cents(500), $lines));
        $this->import();

        $this->willSell(ExternalSales::sumUp('WRONG', $at, Money::cents(500), $lines, fee: Money::cents(-10)), ExternalSales::sumUp('RIGHT', $at, Money::cents(500), $lines, fee: Money::cents(10)));
        $report = $this->import();

        self::assertSame(1, $report->feesUpdated);
        self::assertSame(['WRONG'], array_map(static fn (RefusedSale $sale): string => $sale->reference, $report->refused));
        self::assertSame([], $report->leftOut);
    }

    public function testAnErrorOfTheDatabaseCancelsTheWholeImport(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $this->willSell(self::sale('GOOD', '2030-03-14 10:00', 0, 'Badge'), self::sale('REFUSED', '2030-03-14 11:00', -1, 'Broche'), self::sale(str_repeat('X', 400), '2030-03-14 12:00', 0, 'Pince'));

        try {
            $this->import();
            self::fail('The database error must reach the caller.');
        } catch (\Doctrine\DBAL\Exception) {
        }

        self::assertSame(0, (int) self::getContainer()->get(\Doctrine\DBAL\Connection::class)->fetchOne('SELECT COUNT(*) FROM "order"'));
    }

    public function testAVariantHoldingSeveralSeparatorsInARowIsImportedOnce(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $category = (string) self::getContainer()->get(\App\Product\Application\CreateCategory\CreateCategoryHandler::class)('Affiche', variants: ['A4'])->id();
        self::createProduct('Card', 500, 100, ['A4'], $category);
        $sale = ExternalSales::sumUp('MANY', new \DateTimeImmutable('2030-03-14 10:00'), Money::cents(500), [new ExternalLine('card', 'Card', Money::cents(500), 1, 'A4 · x · · y')]);
        $this->willSell($sale);

        $report = $this->import();

        self::assertSame([1, []], [$report->ordersImported, $report->refused]);
        self::assertSame([1, 0], [$this->import()->ordersAlreadyImported, $report->itemsToLink]);
    }

    private function willSell(ExternalSale ...$sales): void
    {
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn(array_values($sales));
    }

    private static function sale(string $code, string $placedAt, int $shipping, string ...$products): ExternalSale
    {
        $lines = array_values(array_map(static fn (string $name): ExternalLine => new ExternalLine($name, $name, Money::cents(500), 1), $products));

        return new ExternalSale($code, $code, new \DateTimeImmutable($placedAt), $lines, Money::cents(500 * \count($lines) + max(0, $shipping)), Money::cents($shipping));
    }
}
