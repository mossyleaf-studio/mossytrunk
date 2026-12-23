<?php

declare(strict_types=1);

namespace App\Tests\Functional\Reporting\Application;

use App\Event\Application\AddExpense\AddExpense;
use App\Event\Application\AddExpense\AddExpenseHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Reporting\Application\GetEventReport\GetEventReportHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class EventReportTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    protected function setUp(): void
    {
        self::actAsMemberOf();
    }

    public function testReportOnlyCountsTheEventsOrders(): void
    {
        $container = self::getContainer();
        $expo = (string) $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Japan Expo', 'Villepinte', new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')));
        $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Marché', 'Lyon', new \DateTimeImmutable('2026-08-01'), new \DateTimeImmutable('2026-08-01')));
        $container->get(AddExpenseHandler::class)(new AddExpense($expo, 'Stand', 10_000));
        $print = (string) self::createProduct('Print', 1_500, 500);

        $place = $container->get(PlaceOrderHandler::class);
        $place(new PlaceOrder(new \DateTimeImmutable('2026-07-10 12:00'), [new RequestedLine($print, null, 10)]));
        $place(new PlaceOrder(new \DateTimeImmutable('2026-08-01 12:00'), [new RequestedLine($print, null, 1)]));
        $container->get('doctrine')->getManager()->clear();

        $report = $container->get(GetEventReportHandler::class)($expo);

        self::assertSame(1, $report->orders['count']);
        self::assertSame(15_000, $report->orders['turnover']);
        self::assertSame(5_000, $report->orders['costOfGoods']);
        self::assertSame([['label' => 'Stand', 'amount' => 10_000, 'sharedBy' => 1]], $report->expenses['items']);
        self::assertSame(12.8, $report->urssaf['rate']);
        self::assertSame(1_920, $report->urssaf['amount']);
        self::assertSame(15_000 - 5_000 - 10_000 - 1_920, $report->total['result']);
        self::assertSame('Miscellaneous', $report->orders['groups'][0]['category']);
        self::assertSame(['Print'], array_column($report->orders['groups'][0]['products'], 'name'));
        self::assertSame(10, $report->orders['groups'][0]['products'][0]['quantity']);
    }
}
