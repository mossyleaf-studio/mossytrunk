<?php

declare(strict_types=1);

namespace App\Tests\Functional\Commission\Application;

use App\Accounting\Application\DeclarePeriod\DeclarePeriodHandler;
use App\Accounting\Application\ExportOrders\ExportOrdersHandler;
use App\Accounting\Application\GetUrssafOverview\GetUrssafOverviewHandler;
use App\Commission\Application\CreateCommission\CreateCommission;
use App\Commission\Application\CreateCommission\CreateCommissionHandler;
use App\Commission\Application\CreateCustomer\CreateCustomer;
use App\Commission\Application\CreateCustomer\CreateCustomerHandler;
use App\Commission\Application\MarkCommissionPaid\MarkCommissionPaidHandler;
use App\Commission\Domain\BillingAddress;
use App\Commission\Domain\BusinessDetails;
use App\Commission\Domain\CommissionItem;
use App\Commission\Domain\ContactDetails;
use App\Commission\Domain\CustomerKind;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Order\Application\ListOrders\OrderSummaries;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Reporting\Application\Dashboard\GetDashboard\GetDashboardHandler;
use App\Reporting\Application\GetEventReport\GetEventReportHandler;
use App\Reporting\Application\GetStockPotential\GetStockPotentialHandler;
use App\Reporting\Application\ListEvents\ListEventsHandler;
use App\Reporting\Application\ProductsReport\GetProductsReportHandler;
use App\Shared\Domain\Money;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class PaidCommissionChangesNothingTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    public function testAPaidCommissionIsInNoOrderFigure(): void
    {
        self::actAsMemberOf();
        $container = self::getContainer();
        $event = (string) $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Japan Expo', 'Villepinte', new \DateTimeImmutable('2025-07-09'), new \DateTimeImmutable('2025-07-12')));
        $print = self::createProduct('Print', 1_500, 500);
        $container->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2025-07-10 12:00'), [new RequestedLine($print, null, 2)]));
        $container->get(DeclarePeriodHandler::class)('2025-07');
        $figures = static function () use ($container, $event): string {
            $container->get(EntityManagerInterface::class)->clear();

            return serialize([
                $container->get(OrderSummaries::class)->list(),
                $container->get(GetDashboardHandler::class)(2025),
                $container->get(ListEventsHandler::class)(),
                $container->get(GetEventReportHandler::class)($event),
                $container->get(GetProductsReportHandler::class)('2025'),
                $container->get(GetUrssafOverviewHandler::class)(2025),
                $container->get(GetStockPotentialHandler::class)(),
                $container->get(ExportOrdersHandler::class)('2025-01-01', '2025-12-31')->content,
            ]);
        };
        $before = $figures();

        $customer = (string) $container->get(CreateCustomerHandler::class)(new CreateCustomer(CustomerKind::Private, 'Camille Roux', new ContactDetails(), new BillingAddress(), new BusinessDetails()))->id();
        $commission = (string) $container->get(CreateCommissionHandler::class)(new CreateCommission($customer, 'Portrait', new \DateTimeImmutable('2025-07-10'), null, [new CommissionItem('Portrait', 1, Money::cents(45_000))]))->id();
        $container->get(MarkCommissionPaidHandler::class)($commission, new \DateTimeImmutable('2025-07-10'));

        self::assertSame($before, $figures());
    }
}
