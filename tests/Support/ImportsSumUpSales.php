<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Integration\Application\ConfigureConnection\AddConnectionHandler;
use App\Integration\Application\ImportSales\ImportReport;
use App\Integration\Application\ImportSales\ImportSalesHandler;
use App\Order\Application\ListOrders\ListOrdersHandler;
use App\Order\Application\ListOrders\OrderSummaryView;
use Symfony\Component\Translation\LocaleSwitcher;

trait ImportsSumUpSales
{
    use ActsAsUser;
    use CreatesProducts;

    protected function setUp(): void
    {
        self::getContainer()->get(LocaleSwitcher::class)->setLocale('en');
        self::actAsMemberOf();
        ExternalSales::connect(self::getContainer()->get(AddConnectionHandler::class), 'sumup', ['merchant_code' => 'MCODE', 'api_key' => 'sup_sk_test']);
    }

    /**
     * @return array<string, OrderSummaryView>
     */
    private static function ordersBySale(): array
    {
        $orders = [];
        foreach (self::getContainer()->get(ListOrdersHandler::class)() as $order) {
            $orders[$order->externalReferences[0]] = $order;
        }

        return $orders;
    }

    private function import(): ImportReport
    {
        $report = self::getContainer()->get(ImportSalesHandler::class)('sumup');
        self::getContainer()->get('doctrine')->getManager()->clear();

        return $report;
    }

    private function scheduleEvent(string $name, string $start, string $end): void
    {
        self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent($name, 'Lyon', new \DateTimeImmutable($start), new \DateTimeImmutable($end)));
    }
}
