<?php

declare(strict_types=1);

namespace App\Tests\Functional\Integration\Application;

use App\Integration\Application\ExternalSale;
use App\Integration\Infrastructure\Connector\SumUp\FakeSumUpGateway;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Domain\PaymentMethod;
use App\Sales\Application\CreateChannel\CreateChannelHandler;
use App\Sales\Domain\ChannelKind;
use App\Shared\Domain\Money;
use App\Tests\Support\ExternalSales;
use App\Tests\Support\ImportsSumUpSales;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ImportSumUpFeesTest extends KernelTestCase
{
    use ImportsSumUpSales;

    public function testTheFeeSumUpReportedIsChargedOnceKnown(): void
    {
        $this->scheduleEvent('Salon de printemps', '2030-03-14', '2030-03-15');
        self::getContainer()->get(CreateChannelHandler::class)('Stand', ChannelKind::Market, 'sumup');
        self::createProduct('Badge', 1_000, 50);
        $sale = static fn (string $code, ?int $fee): ExternalSale => ExternalSales::sumUp($code, new \DateTimeImmutable('2030-03-14T12:00:00Z'), Money::cents(1_000), [ExternalSales::line('Badge', Money::cents(1_000), 1)], PaymentMethod::Card, null === $fee ? null : Money::cents($fee));
        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([$sale('TX-PAID', 17), $sale('TX-PENDING', null)]);

        self::assertSame(0, $this->import()->feesUpdated);

        $charges = static fn (string $code): array => self::getContainer()->get(GetOrderHandler::class)(self::ordersBySale()[$code]->id)->charges;
        self::assertSame([['label' => 'SumUp fees', 'amount' => 17]], $charges('TX-PAID'));
        self::assertSame([], $charges('TX-PENDING'), 'no fee until SumUp reports it');

        self::getContainer()->get(FakeSumUpGateway::class)->willReturn([$sale('TX-PAID', 17), $sale('TX-PENDING', 19)]);
        self::assertSame(1, $this->import()->feesUpdated);
        self::assertSame([['label' => 'SumUp fees', 'amount' => 19]], $charges('TX-PENDING'));
        self::assertSame(0, $this->import()->feesUpdated);
    }

    public function testAFeeSettledThirtyDaysAfterTheSaleIsStillPickedUpAndOlderSalesAreNotReadAgain(): void
    {
        $this->scheduleEvent('Hiver', '2030-01-01', '2030-01-01');
        $this->scheduleEvent('Printemps', '2030-03-14', '2030-03-14');
        $this->scheduleEvent('Avril', '2030-04-13', '2030-04-13');
        self::getContainer()->get(CreateChannelHandler::class)('Stand', ChannelKind::Market, 'sumup');
        self::createProduct('Badge', 1_000, 50);
        $sale = static fn (string $code, string $placedAt, ?int $fee): ExternalSale => ExternalSales::sumUp($code, new \DateTimeImmutable($placedAt), Money::cents(1_000), [ExternalSales::line('Badge', Money::cents(1_000), 1)], PaymentMethod::Card, null === $fee ? null : Money::cents($fee));
        $gateway = self::getContainer()->get(FakeSumUpGateway::class);

        $gateway->willReturn([$sale('TX-OLD', '2030-01-01T12:00:00Z', 12), $sale('TX-A', '2030-03-14T12:00:00Z', null), $sale('TX-B', '2030-04-13T12:00:00Z', 15)]);
        $first = $this->import();
        self::assertSame([3, 3, null], [$first->ordersImported, $gateway->paymentsServed(), $gateway->paymentsSince()]);

        $gateway->willReturn([$sale('TX-OLD', '2030-01-01T12:00:00Z', 12), $sale('TX-A', '2030-03-14T12:00:00Z', 19), $sale('TX-B', '2030-04-13T12:00:00Z', 15)]);
        $second = $this->import();

        self::assertSame([1, 2, 2], [$second->feesUpdated, $gateway->paymentsServed(), $second->ordersAlreadyImported]);
        self::assertEquals(new \DateTimeImmutable('2030-03-09T12:00:00Z'), $gateway->paymentsSince());
        self::assertSame([['label' => 'SumUp fees', 'amount' => 19]], self::getContainer()->get(GetOrderHandler::class)(self::ordersBySale()['TX-A']->id)->charges);
    }

    public function testASaleLeftWaitingMoreThanTheWindowBeforeTheNewestImportedOneIsImportedOnceItsEventExists(): void
    {
        $this->scheduleEvent('Avril', '2030-04-13', '2030-04-13');
        self::getContainer()->get(CreateChannelHandler::class)('Stand', ChannelKind::Market, 'sumup');
        self::createProduct('Badge', 1_000, 50);
        $sale = static fn (string $code, string $placedAt): ExternalSale => ExternalSales::sumUp($code, new \DateTimeImmutable($placedAt), Money::cents(1_000), [ExternalSales::line('Badge', Money::cents(1_000), 1)], PaymentMethod::Card, null);
        $gateway = self::getContainer()->get(FakeSumUpGateway::class);
        $gateway->willReturn([$sale('TX-WAITING', '2030-02-01T12:00:00Z'), $sale('TX-B', '2030-04-13T12:00:00Z')]);

        $first = $this->import();
        $this->scheduleEvent('Février', '2030-02-01', '2030-02-01');
        $second = $this->import();
        $third = $this->import();

        self::assertSame([1, 1], [$first->ordersImported, $first->ordersWithoutEvent]);
        self::assertSame([1, 0], [$second->ordersImported, $second->ordersWithoutEvent]);
        self::assertEquals(new \DateTimeImmutable('2030-03-09T12:00:00Z'), $gateway->paymentsSince());
        self::assertSame([0, 1], [$third->ordersImported, $third->ordersAlreadyImported]);
    }
}
