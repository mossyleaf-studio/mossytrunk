<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Infrastructure\Persistence;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Event\Domain\EventRepository;
use App\Order\Domain\Basket;
use App\Order\Domain\EventReference;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderRepository;
use App\Product\Domain\ProductRepository;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\ChannelCostKind;
use App\Shared\Domain\ChannelRate;
use App\Shared\Domain\CostLabel;
use App\Shared\Domain\Money;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\Json;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class ChannelRatesColumnTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    public function testTheRatesOfAnOrderAreStoredAsJsonbAndSurviveARoundTrip(): void
    {
        self::actAsMemberOf();
        $eventId = self::getContainer()->get(ScheduleEventHandler::class)(
            new ScheduleEvent('Geek Days', 'Lille', new \DateTimeImmutable('2026-11-21'), new \DateTimeImmutable('2026-11-22')),
        );
        $sticker = Ulid::fromString(self::createProduct('Sticker Fox', 300, 18));
        $event = self::getContainer()->get(EventRepository::class)->get($eventId);
        $rates = [new ChannelRate('Transaction', ChannelCostKind::Fixed, 20), new ChannelRate('Commission', ChannelCostKind::Percent, 650)];
        $order = Order::place('CMD-RATES', $event->workspace(), new EventReference($event->id(), $event->name(), $event->period()), BusinessTime::at('2026-11-21 15:00'), new Basket([
            new OrderedItem(self::getContainer()->get(ProductRepository::class)->get($sticker)->sellable(null), 3),
        ]), null, $rates);
        self::getContainer()->get(OrderRepository::class)->add($order);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $connection = self::getContainer()->get(Connection::class);
        self::assertSame('jsonb', $connection->fetchOne("SELECT data_type FROM information_schema.columns WHERE table_name = 'order' AND column_name = 'channel_rates'"));
        $stored = $connection->fetchOne('SELECT channel_rates::text FROM "order" WHERE id = ?', [$order->id()->toRfc4122()]);
        self::assertIsString($stored);
        self::assertEquals(['label' => 'Commission', 'kind' => 'percent', 'amount' => 650], Json::array(Json::decode($stored), 1));

        $reloaded = self::getContainer()->get(OrderRepository::class)->get($order->id());
        $reloaded->settleSaleFee('sumup', 'TX1', Money::zero(), CostLabel::of('Frais SumUp'));
        self::assertSame([20, 59], array_map(static fn ($charge): int => $charge->amount->amount(), $reloaded->figures()->channelCharges()));
    }
}
