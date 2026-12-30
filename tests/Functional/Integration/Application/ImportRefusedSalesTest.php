<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Application;

use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\ConnectionOpening;
use App\Integration\Application\ExternalLine;
use App\Integration\Application\ExternalSale;
use App\Integration\Application\ImportSales\ImportRuns;
use App\Integration\Application\ImportSales\ImportSalesHandler;
use App\Integration\Application\ImportSales\RefusedSale;
use App\Integration\Application\ImportSales\SaleAttempts;
use App\Integration\Application\ImportSales\SaleOutcome;
use App\Integration\Application\ImportSales\ServiceSales;
use App\Integration\Infrastructure\Connector\SumUp\FakeSumUpGateway;
use App\Integration\Infrastructure\Connector\Website\FakeWebsiteGateway;
use App\Order\Application\MergeOrders\MergeOrdersHandler;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Shared\Application\AtomicChange;
use App\Shared\Application\IsolatedChange;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Money;
use App\Tests\Support\ExternalSales;
use App\Tests\Support\ImportsSumUpSales;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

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
        $products = self::getContainer()->get(ListProductsHandler::class)();
        self::assertEqualsCanonicalizing(['Badge', 'Broche'], array_column($products, 'name'));
        self::assertEqualsCanonicalizing(['MIS-BAD', 'MIS-BRO'], array_column($products, 'reference'));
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

        self::assertSame([], self::getContainer()->get(Connection::class)->fetchFirstColumn('SELECT id FROM "order"'));
    }

    public function testAVariantHoldingSeveralSeparatorsInARowIsImportedOnce(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $category = (string) self::getContainer()->get(CreateCategoryHandler::class)('Affiche', variants: ['A4'])->id();
        self::createProduct('Card', 500, 100, ['A4'], $category);
        $sale = ExternalSales::sumUp('MANY', new \DateTimeImmutable('2030-03-14 10:00'), Money::cents(500), [new ExternalLine('card', 'Card', Money::cents(500), 1, 'A4 · x · · y')]);
        $this->willSell($sale);

        $report = $this->import();

        self::assertSame([1, []], [$report->ordersImported, $report->refused]);
        self::assertSame([1, 0], [$this->import()->ordersAlreadyImported, $report->itemsToLink]);
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function testEverySaleOfARefusedMergedOrderIsReported(bool $fee): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $at = new \DateTimeImmutable('2030-03-14 10:00');
        $lines = [new ExternalLine('badge', 'Badge', Money::cents(500), 1)];
        $changed = static fn (string $code): ExternalSale => new ExternalSale($code, $code, $at, $lines, Money::cents(500), Money::zero(), fee: $fee ? Money::cents(10) : null, cancelledAt: $fee ? null : $at);
        $this->willSell(ExternalSales::sumUp('ONE', $at, Money::cents(500), $lines), ExternalSales::sumUp('TWO', $at, Money::cents(500), $lines));
        $this->import();
        $orders = self::ordersBySale();
        self::getContainer()->get(MergeOrdersHandler::class)($orders['ONE']->id, $orders['TWO']->id);
        self::getContainer()->get('doctrine')->getManager()->clear();
        $this->willSell($changed('ONE'), $changed('TWO'));
        $refusing = self::createStub(IsolatedChange::class);
        $refusing->method('attempt')->willReturn(new class('refused') extends DomainException {});
        $attempts = new SaleAttempts($refusing);
        $opened = self::getContainer()->get(ConnectionOpening::class)->ofService('sumup');
        $serviceSales = self::getContainer()->get(ServiceSales::class);

        $fetched = $serviceSales->settle($opened, $serviceSales->read($opened), $attempts);

        self::assertSame([0, 0], [$fetched->feesUpdated, $fetched->cancelled]);
        self::assertSame(['ONE', 'TWO'], array_map(static fn (RefusedSale $sale): string => $sale->reference, $attempts->refused()));
    }

    public function testAnAcceptedAttemptLeavesNoSavepointOpen(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::getContainer()->get(IsolatedChange::class)->attempt(static function (): void {});
        $this->expectException(\Doctrine\DBAL\Exception::class);

        $connection->rollbackSavepoint('isolated_change');
    }

    public function testRefusedAttemptsLeaveNoSavepointHoldingALock(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        $isolated = self::getContainer()->get(IsolatedChange::class);
        $connection->executeStatement('CREATE TEMPORARY TABLE written (i int)');
        $write = static function () use ($connection): void {
            $connection->executeStatement('INSERT INTO written VALUES (1)');
        };
        $locks = static function () use ($connection, $write): mixed {
            $write();

            return $connection->fetchOne("SELECT count(*) FROM pg_locks WHERE pid = pg_backend_pid() AND locktype = 'transactionid'");
        };
        $held = $locks();

        for ($i = 0; $i < 5; ++$i) {
            $isolated->attempt(static function () use ($write): void {
                $write();
                throw new class('refused') extends DomainException {};
            });
        }

        self::assertSame($held, $locks());
        self::assertSame(2, $connection->fetchOne('SELECT count(*) FROM written'));
    }

    public function testALongImportForgetsTheSalesItHasKeptEveryHundred(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        $this->willSell(...array_map(static fn (int $i): ExternalSale => self::sale('S'.$i, '2030-03-14 10:00', 0, 'Badge'), range(1, 201)));
        $isolated = new class(self::getContainer()->get(IsolatedChange::class)) implements IsolatedChange {
            public int $forgotten = 0;

            public function __construct(private readonly IsolatedChange $real)
            {
            }

            public function attempt(callable $change): ?DomainException
            {
                return $this->real->attempt($change);
            }

            public function forgetHeld(): void
            {
                ++$this->forgotten;
                $this->real->forgetHeld();
            }
        };
        $opened = self::getContainer()->get(ConnectionOpening::class)->ofService('sumup');
        $serviceSales = self::getContainer()->get(ServiceSales::class);
        $attempts = new SaleAttempts($isolated);
        $fetched = $serviceSales->settle($opened, $serviceSales->read($opened), $attempts);
        $forgottenBefore = $isolated->forgotten;
        $run = self::getContainer()->get(ImportRuns::class)->start($fetched, $opened->connector);

        $outcomes = array_map(static fn (ExternalSale $sale): SaleOutcome => $run->attempt($sale, $attempts), array_values($fetched->toImport));

        self::assertSame([2, 201], [$isolated->forgotten - $forgottenBefore, \count(array_keys($outcomes, SaleOutcome::Imported, true))]);
        self::assertSame(1, $run->growth()->createdCount());
    }

    public function testAnImportReplacesTheWaitingDateAnotherOneSavedWhileItReadTheService(): void
    {
        $this->willSell();
        $connection = self::getContainer()->get(Connection::class);
        $afterAnotherImport = new class(self::getContainer()->get(AtomicChange::class), $connection) implements AtomicChange {
            public function __construct(private readonly AtomicChange $real, private readonly Connection $connection)
            {
            }

            public function apply(callable $change, ?Ulid $workspace = null): mixed
            {
                $this->connection->executeStatement("UPDATE service_connection SET waiting_since = '2030-01-10 10:00'");

                return $this->real->apply($change, $workspace);
            }
        };
        $container = self::getContainer();
        $import = new ImportSalesHandler($container->get(ConnectionOpening::class), $container->get(ServiceSales::class), $container->get(ImportRuns::class), $afterAnotherImport, $container->get(IsolatedChange::class));

        $import('sumup');

        self::assertSame([null], $connection->fetchFirstColumn('SELECT waiting_since FROM service_connection'));
    }

    public function testEveryUnknownLineOfAWaitingSaleIsKeptToBeLinked(): void
    {
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'website', ['address' => 'https://shop.example', 'token' => 'integration-token-0123456789abcdef']);
        $lines = [ExternalSales::listing('A', 'Un', 400, 1, sku: 'A'), ExternalSales::listing('B', 'Deux', 400, 1, sku: 'B')];
        self::getContainer()->get(FakeWebsiteGateway::class)->willReturn([ExternalSales::website('ML-1', new \DateTimeImmutable('2030-03-14 10:00'), $lines)]);
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');

        $report = self::getContainer()->get(ImportSalesHandler::class)('website');

        self::assertSame([1, 2], [$report->ordersWaitingForItems, $report->itemsToLink]);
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
