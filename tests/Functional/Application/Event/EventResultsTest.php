<?php

declare(strict_types=1);

namespace App\Tests\Functional\Application\Event;

use App\Application\Event\AddExpense\AddExpense;
use App\Application\Event\AddExpense\AddExpenseHandler;
use App\Application\Event\EventResults;
use App\Application\Event\ScheduleEvent\ScheduleEvent;
use App\Application\Event\ScheduleEvent\ScheduleEventHandler;
use App\Application\Order\PlaceOrder\PlaceOrder;
use App\Application\Order\PlaceOrder\PlaceOrderHandler;
use App\Application\Order\RequestedLine;
use App\Domain\Event\EventRepository;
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

    public function testByEventGivesEveryEventItsFigures(): void
    {
        [$expo, $market] = $this->twoEventsWithOrders();

        $results = self::getContainer()->get(EventResults::class)->byEvent();

        self::assertEqualsCanonicalizing([$expo, $market], array_keys($results));
        self::assertSame(15_000, $results[$expo]->turnover->amount());
        self::assertSame(10_000, $results[$expo]->expenses->amount());
        self::assertSame(1_500, $results[$market]->turnover->amount());
        self::assertSame(0, $results[$market]->expenses->amount());
    }

    public function testOfOneEventEqualsItsFiguresAmongAllEvents(): void
    {
        [$expo, $market] = $this->twoEventsWithOrders();
        $container = self::getContainer();
        $results = $container->get(EventResults::class);
        $events = $container->get(EventRepository::class);

        foreach ([$expo, $market] as $id) {
            self::assertEquals($results->byEvent()[$id], $results->of($events->get(Ulid::fromString($id))));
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
