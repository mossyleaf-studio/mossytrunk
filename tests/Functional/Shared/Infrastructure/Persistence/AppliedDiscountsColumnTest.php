<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Infrastructure\Persistence;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Event\Domain\EventRepository;
use App\Order\Domain\Basket;
use App\Order\Domain\EventReference;
use App\Order\Domain\NoChannelCharges;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderRepository;
use App\Product\Domain\ProductRepository;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\CoveredUnits;
use App\Shared\Domain\DiscountAction;
use App\Shared\Domain\DiscountActionKind;
use App\Shared\Domain\Money;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\Json;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class AppliedDiscountsColumnTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    public function testTheColumnIsJsonb(): void
    {
        self::actAsMemberOf();

        self::assertSame('jsonb', $this->connection()->fetchOne(
            "SELECT data_type FROM information_schema.columns WHERE table_name = 'order' AND column_name = 'applied_discounts'",
        ));
    }

    public function testManualAndCoveringDiscountsSurviveARoundTrip(): void
    {
        self::actAsMemberOf();
        $eventId = self::getContainer()->get(ScheduleEventHandler::class)(
            new ScheduleEvent('Geek Days', 'Lille', new \DateTimeImmutable('2026-11-21'), new \DateTimeImmutable('2026-11-22')),
        );
        $sticker = Ulid::fromString(self::createProduct('Sticker Fox', 300, 18));
        $rule = new Ulid();
        $discounts = [
            new AppliedDiscount('Remise SumUp', Money::cents(20)),
            new AppliedDiscount('3 Stickers', Money::cents(100), $rule, null, [new CoveredUnits($sticker, 'Fox', 3)]),
            new AppliedDiscount('Geste', Money::cents(30), new Ulid(), DiscountAction::of(DiscountActionKind::AmountOff, 30)),
        ];
        $event = self::getContainer()->get(EventRepository::class)->get($eventId);
        $order = Order::place('CMD-JSON', $event->workspace(), new EventReference($event->id(), $event->name(), $event->period()), BusinessTime::at('2026-11-21 15:00'), new Basket([
            new OrderedItem(self::getContainer()->get(ProductRepository::class)->get($sticker)->sellable(null), 3),
        ], $discounts), null, new NoChannelCharges());
        self::getContainer()->get(OrderRepository::class)->add($order);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        self::assertEquals($discounts, self::getContainer()->get(OrderRepository::class)->get($order->id())->appliedDiscounts());
        $stored = $this->connection()->fetchOne('SELECT applied_discounts::text FROM "order" WHERE id = ?', [$order->id()->toRfc4122()]);
        self::assertIsString($stored);
        self::assertEquals(
            ['label' => '3 Stickers', 'amount' => 100, 'ruleId' => (string) $rule, 'covers' => [['productId' => (string) $sticker, 'variant' => 'Fox', 'quantity' => 3]]],
            Json::array(Json::decode($stored), 1),
        );
    }

    private function connection(): Connection
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }
}
