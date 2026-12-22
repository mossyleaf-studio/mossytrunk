<?php

declare(strict_types=1);

namespace App\Tests\Functional\Reporting\Application;

use App\Event\Application\AddExpense\AddExpense;
use App\Event\Application\AddExpense\AddExpenseHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Event\Domain\EventRepository;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Reporting\Application\EventResults;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class EventResultsTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    protected function setUp(): void
    {
        self::actAsMemberOf();
    }

    public function testByEventGivesEveryEventItsFiguresAndOfGivesTheSameForOneEvent(): void
    {
        [$expo, $market] = $this->twoEventsWithOrders();
        $results = self::getContainer()->get(EventResults::class);
        $events = self::getContainer()->get(EventRepository::class);

        $byEvent = $results->byEvent($events->all());

        self::assertEqualsCanonicalizing([$expo, $market], array_keys($byEvent));
        self::assertSame(15_000, $byEvent[$expo]->turnover->amount());
        self::assertSame(10_000, $byEvent[$expo]->expenses->amount());
        self::assertSame(1_500, $byEvent[$market]->turnover->amount());
        self::assertSame(0, $byEvent[$market]->expenses->amount());
        foreach ([$expo, $market] as $id) {
            self::assertEquals($byEvent[$id], $results->of($events->get(Ulid::fromString($id)), $events->all()));
        }
    }

    /**
     * @return array{string, string}
     */
    private function twoEventsWithOrders(): array
    {
        $container = self::getContainer();
        $schedule = $container->get(ScheduleEventHandler::class);
        $expo = (string) $schedule(new ScheduleEvent('Japan Expo', 'Villepinte', new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')));
        $market = (string) $schedule(new ScheduleEvent('Marché', 'Lyon', new \DateTimeImmutable('2026-08-01'), new \DateTimeImmutable('2026-08-01')));
        $container->get(AddExpenseHandler::class)(new AddExpense($expo, 'Stand', 10_000));
        $print = (string) self::createProduct('Print', 1_500, 500);
        $place = $container->get(PlaceOrderHandler::class);
        $place(new PlaceOrder(new \DateTimeImmutable('2026-07-10 12:00'), [new RequestedLine($print, null, 10)]));
        $place(new PlaceOrder(new \DateTimeImmutable('2026-08-01 12:00'), [new RequestedLine($print, null, 1)]));
        $container->get('doctrine')->getManager()->clear();

        return [$expo, $market];
    }
}
