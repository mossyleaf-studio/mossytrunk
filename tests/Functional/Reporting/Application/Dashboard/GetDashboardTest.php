<?php

declare(strict_types=1);

namespace App\Tests\Functional\Reporting\Application\Dashboard;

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
use App\Event\Application\AddExpense\AddExpense;
use App\Event\Application\AddExpense\AddExpenseHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\CreateCategory\CreateCategoryHandler;
use App\Reporting\Application\Dashboard\GetDashboard\GetDashboardHandler;
use App\Shared\Domain\Money;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class GetDashboardTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    protected function setUp(): void
    {
        self::actAsMemberOf();
    }

    public function testMonthlyAndYearlyResults(): void
    {
        $container = self::getContainer();
        $expo = (string) $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Japan Expo', 'Villepinte', new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')));
        $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Marché', 'Lyon', new \DateTimeImmutable('2025-12-06'), new \DateTimeImmutable('2025-12-06')));
        $container->get(AddExpenseHandler::class)(new AddExpense($expo, 'Stand', 10_000));
        $print = (string) self::createProduct('Print', 1_500, 500);
        $place = $container->get(PlaceOrderHandler::class);
        $place(new PlaceOrder(new \DateTimeImmutable('2026-07-10 12:00'), [new RequestedLine($print, null, 10)]));
        $place(new PlaceOrder(new \DateTimeImmutable('2025-12-06 12:00'), [new RequestedLine($print, null, 2)]));
        $container->get('doctrine')->getManager()->clear();

        $dashboard = $container->get(GetDashboardHandler::class)(2026);

        self::assertSame(2026, $dashboard->year);
        self::assertSame([2026, 2025], $dashboard->years);
        self::assertCount(12, $dashboard->months);
        self::assertSame(15_000, $dashboard->months[6]['turnover']);
        self::assertSame(10_000, $dashboard->months[6]['expenses']);
        self::assertSame(0, $dashboard->months[0]['turnover']);
        self::assertSame(15_000 - 5_000 - 10_000 - 1_920, $dashboard->total['result']);
        self::assertSame([2026, 2025], array_column($dashboard->byYear, 'year'));
        self::assertSame(3_000, $dashboard->byYear[1]['turnover']);
        self::assertSame(['Japan Expo'], array_column($dashboard->events, 'name'));
        self::assertSame($dashboard->total['result'], $dashboard->events[0]['result']);
        self::assertSame([['id' => $print, 'name' => 'Print', 'categoryName' => 'Miscellaneous', 'quantity' => 10, 'sales' => 15_000]], $dashboard->products);
        self::assertSame([['name' => 'Miscellaneous', 'quantity' => 10, 'sales' => 15_000]], $dashboard->categories);
    }

    public function testEventsAreRankedByResultAndSalesGroupedByCategory(): void
    {
        $container = self::getContainer();
        $schedule = $container->get(ScheduleEventHandler::class);
        $good = (string) $schedule(new ScheduleEvent('Bon salon', 'Lyon', new \DateTimeImmutable('2027-03-06'), new \DateTimeImmutable('2027-03-06')));
        $bad = (string) $schedule(new ScheduleEvent('Salon raté', 'Lille', new \DateTimeImmutable('2027-04-10'), new \DateTimeImmutable('2027-04-10')));
        $container->get(AddExpenseHandler::class)(new AddExpense($bad, 'Stand', 5_000));
        $prints = (string) $container->get(CreateCategoryHandler::class)('Print')->id();
        $print = (string) self::createProduct('Forêt', 1_500, 300, [], $prints);
        $sticker = (string) self::createProduct('Sticker', 400);
        $place = $container->get(PlaceOrderHandler::class);
        $place(new PlaceOrder(new \DateTimeImmutable('2027-03-06 12:00'), [new RequestedLine($print, null, 2), new RequestedLine($sticker, null, 1)]));
        $container->get('doctrine')->getManager()->clear();

        $dashboard = $container->get(GetDashboardHandler::class)(2027);

        self::assertSame([$good, $bad], array_column($dashboard->events, 'id'));
        self::assertSame(['Print Forêt', 'Sticker'], array_column($dashboard->products, 'name'));
        self::assertSame([['name' => 'Print', 'quantity' => 2, 'sales' => 3_000], ['name' => 'Miscellaneous', 'quantity' => 1, 'sales' => 400]], $dashboard->categories);
        self::assertSame(1, $dashboard->alerts->article->withoutCost);
    }

    public function testAPaidCommissionCountsInTheMonthOfItsPaymentAndAnUnpaidOneNowhere(): void
    {
        $container = self::getContainer();
        $customer = (string) $container->get(CreateCustomerHandler::class)(new CreateCustomer(CustomerKind::Private, 'Camille Roux', new ContactDetails(), new BillingAddress(), new BusinessDetails()))->id();
        $create = $container->get(CreateCommissionHandler::class);
        $paid = (string) $create(new CreateCommission($customer, 'Portrait', new \DateTimeImmutable('2024-12-20'), null, [new CommissionItem('Portrait', 2, Money::cents(20_000)), new CommissionItem('Cadre', 1, Money::cents(5_000))]))->id();
        $create(new CreateCommission($customer, 'Affiche', new \DateTimeImmutable('2025-01-05'), null, [new CommissionItem('Affiche', 1, Money::cents(9_000))]));
        $container->get(MarkCommissionPaidHandler::class)($paid, new \DateTimeImmutable('2025-01-31'));

        $dashboard = $container->get(GetDashboardHandler::class)(2025);

        self::assertSame([1, 45_000], [$dashboard->months[0]['commissionCount'], $dashboard->months[0]['commissions']]);
        self::assertSame(0, $dashboard->months[1]['commissions']);
        self::assertSame(5_477, $dashboard->total['commissionContributions']);
        self::assertSame(0, $dashboard->total['turnover']);
        self::assertSame(45_000 - 5_477, $dashboard->total['result']);
        self::assertSame([2025], array_column($dashboard->byYear, 'year'));
    }

    public function testYearWithoutDataIsStillSelectable(): void
    {
        $dashboard = self::getContainer()->get(GetDashboardHandler::class)(2031);

        self::assertSame([2031], $dashboard->years);
        self::assertSame(0, $dashboard->total['turnover']);
        self::assertSame([], $dashboard->byYear);
        self::assertSame([], $dashboard->events);
        self::assertSame([], $dashboard->products);
    }
}
