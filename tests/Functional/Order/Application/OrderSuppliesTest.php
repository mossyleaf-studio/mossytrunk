<?php

declare(strict_types=1);

namespace App\Tests\Functional\Order\Application;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Event\Domain\EventRepository;
use App\Order\Application\AddOrderSupplies\AddOrderSupplies;
use App\Order\Application\AddOrderSupplies\AddOrderSuppliesHandler;
use App\Order\Application\DeleteOrders\DeleteOrders;
use App\Order\Application\DeleteOrders\DeleteOrdersHandler;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RemoveOrderSupply\RemoveOrderSupplyHandler;
use App\Order\Application\RequestedLine;
use App\Order\Domain\Basket;
use App\Order\Domain\EventReference;
use App\Order\Domain\Exception\OrdersOnSeveralChannels;
use App\Order\Domain\Exception\SupplyNotOnChannel;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderRepository;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Application\GetProduct\GetProductHandler;
use App\Product\Domain\ProductKind;
use App\Product\Domain\ProductRepository;
use App\Reporting\Application\ProductMovement;
use App\Sales\Application\CreateChannel\CreateChannelHandler;
use App\Sales\Application\OfferSupplies\OfferSuppliesHandler;
use App\Sales\Domain\ChannelKind;
use App\Sales\Domain\Exception\NotASupply;
use App\Sales\Domain\SalesChannelRepository;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Stock\Application\TakeStockCheck\CountedItem;
use App\Stock\Application\TakeStockCheck\TakeStockCheck;
use App\Stock\Application\TakeStockCheck\TakeStockCheckHandler;
use App\Stock\Domain\StockRepository;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class OrderSuppliesTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private string $sticker;
    private string $sleeve;
    private string $event;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        $container = self::getContainer();
        $this->sticker = self::createProduct('Sticker', 400);
        $container->get(RestockHandler::class)(new Restock($this->sticker, null, 10, 1_000));
        $this->sleeve = (string) $container->get(CreateProductHandler::class)(new CreateProduct('Pochette', 0, kind: ProductKind::Supply));
        $container->get(RestockHandler::class)(new Restock($this->sleeve, null, 100, 500));
        $this->event = (string) $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-14')));
    }

    public function testSuppliesOfferedByTheChannelAreTakenFromStockForEachOrder(): void
    {
        $this->offerOnMain([$this->sleeve]);
        [$first, $second] = [$this->placeOrder(), $this->placeOrder()];

        self::assertSame(2, $this->add([$first, $second], 2));
        $this->add([$first], 1);

        $view = self::getContainer()->get(GetOrderHandler::class)($first);
        self::assertSame([['label' => 'Pochette', 'quantity' => 3, 'cost' => 15]], array_map(static fn (array $supply): array => ['label' => $supply['label'], 'quantity' => $supply['quantity'], 'cost' => $supply['cost']], $view->supplies));
        self::assertSame([15, 400 - 100 - 15], [$view->suppliesCost, $view->margin]);
        self::assertSame(95, $this->sleevesOnHand());
        $movements = self::getContainer()->get(GetProductHandler::class)($this->sleeve)->movements;
        self::assertEqualsCanonicalizing([-3, -2], array_column(array_values(array_filter($movements, static fn (ProductMovement $movement): bool => 'supply' === $movement->kind)), 'quantity'));

        self::getContainer()->get(RemoveOrderSupplyHandler::class)($first, $view->supplies[0]['id']);
        self::getContainer()->get(DeleteOrdersHandler::class)(new DeleteOrders([$second]));
        self::assertSame(100, $this->sleevesOnHand());
    }

    public function testASupplyNotOfferedByTheOrderChannelIsRefused(): void
    {
        $order = $this->placeOrder();

        $this->expectException(SupplyNotOnChannel::class);
        $this->add([$order], 1);
    }

    public function testOnlyASupplyCanBeOffered(): void
    {
        $this->expectException(NotASupply::class);
        $this->offerOnMain([$this->sticker]);
    }

    public function testSuppliesAreAddedToOrdersOfOneChannelAtOnce(): void
    {
        $this->offerOnMain([$this->sleeve]);
        $container = self::getContainer();
        $stand = $container->get(SalesChannelRepository::class)->get($container->get(CreateChannelHandler::class)('Stand', ChannelKind::Market, null));
        $event = $container->get(EventRepository::class)->get(Ulid::fromString($this->event));
        $item = $container->get(ProductRepository::class)->get(Ulid::fromString($this->sticker))->prices()->sellableOn(null, null);
        $elsewhere = Order::place('EXT-1', $event->workspace(), new EventReference($event->id(), $event->name(), $event->period()), new \DateTimeImmutable('2030-03-14 15:00'), new Basket([new OrderedItem($item, 1)]), $stand->id(), []);
        $container->get(OrderRepository::class)->add($elsewhere);
        $container->get(EntityManagerInterface::class)->flush();

        $this->expectException(OrdersOnSeveralChannels::class);
        $this->add([$this->placeOrder(), (string) $elsewhere->id()], 1);
    }

    public function testEachOrderUsesTheStockChecksOfItsOwnEventAndExplainsEachUnitOnce(): void
    {
        $container = self::getContainer();
        $channel = (string) $container->get(CreateChannelHandler::class)('Cadeaux', ChannelKind::Direct, null);
        $container->get(OfferSuppliesHandler::class)($channel, [$this->sleeve]);
        $other = (string) $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Marché', 'Lille', new \DateTimeImmutable('2030-04-14'), new \DateTimeImmutable('2030-04-14')));
        $container->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->event, [new CountedItem($this->sleeve, null, 97)]));
        $container->get(TakeStockCheckHandler::class)(new TakeStockCheck($other, [new CountedItem($this->sleeve, null, 96)]));
        $orders = [
            $this->placeOrder($channel, $this->event),
            $this->placeOrder($channel, $this->event),
            $this->placeOrder($channel, $other, '2030-04-14'),
            $this->placeOrder($channel),
        ];

        $this->add($orders, 2);

        self::assertSame(92, $this->sleevesOnHand());
        foreach ($orders as $order) {
            self::assertSame(10, self::getContainer()->get(GetOrderHandler::class)($order)->suppliesCost);
        }
    }

    /**
     * @param list<string> $supplyIds
     */
    private function offerOnMain(array $supplyIds): void
    {
        self::getContainer()->get(OfferSuppliesHandler::class)((string) self::getContainer()->get(SalesChannelRepository::class)->main()->id(), $supplyIds);
    }

    public function testSeveralSuppliesAreAddedAtOnce(): void
    {
        $flyer = (string) self::getContainer()->get(CreateProductHandler::class)(new CreateProduct('Flyer', 0, kind: ProductKind::Supply));
        $this->offerOnMain([$this->sleeve, $flyer]);
        $order = $this->placeOrder();

        self::getContainer()->get(AddOrderSuppliesHandler::class)(new AddOrderSupplies([$order], [new RequestedLine($this->sleeve, null, 2), new RequestedLine($flyer, null, 1)]));

        $supplies = self::getContainer()->get(GetOrderHandler::class)($order)->supplies;
        self::assertEqualsCanonicalizing([['Pochette', 2], ['Flyer', 1]], array_map(static fn (array $supply): array => [$supply['label'], $supply['quantity']], $supplies));
    }

    private function placeOrder(?string $channelId = null, ?string $eventId = null, string $day = '2030-03-14'): string
    {
        return (string) self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable("$day 12:00"), [new RequestedLine($this->sticker, null, 1)], channelId: $channelId, eventId: $eventId))->id();
    }

    /**
     * @param list<string> $orderIds
     */
    private function add(array $orderIds, int $quantity): int
    {
        return self::getContainer()->get(AddOrderSuppliesHandler::class)(new AddOrderSupplies($orderIds, [new RequestedLine($this->sleeve, null, $quantity)]));
    }

    private function sleevesOnHand(): int
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $container = self::getContainer();

        return $container->get(StockRepository::class)->find(Ulid::fromString($this->sleeve), null)?->onHand() ?? 0;
    }
}
