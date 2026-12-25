<?php

declare(strict_types=1);

namespace App\Tests\Functional\Order\Application;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Order\Application\DeleteOrders\DeleteOrders;
use App\Order\Application\DeleteOrders\DeleteOrdersHandler;
use App\Order\Application\ListOrders\ListOrdersHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Order\Domain\Exception\TooManyOrdersDeleted;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Shared\Domain\Exception\NotFound;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Stock\Application\TakeStockCheck\CountedItem;
use App\Stock\Application\TakeStockCheck\TakeStockCheck;
use App\Stock\Application\TakeStockCheck\TakeStockCheckHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\DomainExceptions;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class DeleteOrdersTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    public function testTheSelectedOrdersGoAndPutTheirUnitsBackInStock(): void
    {
        self::actAsMemberOf();
        [$first, $second, $kept] = $this->placeOrders(3);

        self::assertSame(2, $this->delete([$first, $second, $first]));

        self::assertSame([$kept], array_column(self::getContainer()->get(ListOrdersHandler::class)(), 'id'));
        self::assertSame(9, self::getContainer()->get(ListProductsHandler::class)()[0]->onHand);
    }

    public function testADeletionReadsOnceMorePerExtraProductWhateverTheOrders(): void
    {
        self::actAsMemberOf();

        self::assertSame(8, $this->readsOfDeletingAroundAStockCheck(10) - $this->readsOfDeletingAroundAStockCheck(2));
    }

    public function testAThousandOrdersAtMostAreDeletedAtOnce(): void
    {
        self::actAsMemberOf();
        [$order] = $this->placeOrders(1);
        $unknown = static fn (int $count): array => array_map(static fn (): string => (string) new Ulid(), range(1, $count));

        DomainExceptions::assertThrown(new TooManyOrdersDeleted(1_000), fn () => $this->delete([$order, ...$unknown(1_000)]));
        try {
            $this->delete([$order, ...$unknown(999)]);
            self::fail('unknown orders were deleted');
        } catch (NotFound) {
        }

        self::assertCount(1, self::getContainer()->get(ListOrdersHandler::class)());
    }

    public function testAnOrderOfAnotherWorkspaceAbortsTheDeletion(): void
    {
        self::actAsMemberOf('Atelier B');
        [$other] = $this->placeOrders(1);
        self::actAsMemberOf('Atelier A');
        [$mine] = $this->placeOrders(1);

        try {
            $this->delete([$mine, $other]);
            self::fail('an order of another workspace was deleted');
        } catch (NotFound) {
        }

        self::getContainer()->get('doctrine')->getManager()->clear();
        self::assertCount(1, self::getContainer()->get(ListOrdersHandler::class)());
    }

    /**
     * @param list<string> $orderIds
     */
    private function delete(array $orderIds): int
    {
        $deleted = self::getContainer()->get(DeleteOrdersHandler::class)(new DeleteOrders($orderIds));
        self::getContainer()->get('doctrine')->getManager()->clear();

        return $deleted;
    }

    private function readsOfDeletingAroundAStockCheck(int $half): int
    {
        $container = self::getContainer();
        $stickers = array_map(static fn (int $i): string => self::createProduct("Sticker $half-$i", 400), range(1, $half));
        foreach ($stickers as $sticker) {
            $container->get(RestockHandler::class)(new Restock($sticker, null, 100, 1_000));
        }
        $day = new \DateTimeImmutable("2030-03-$half");
        $event = (string) $container->get(ScheduleEventHandler::class)(new ScheduleEvent("Salon $half", 'Lyon', $day, $day));
        $place = static fn (string $sticker): string => (string) $container->get(PlaceOrderHandler::class)(new PlaceOrder($day->modify('+12 hours'), [new RequestedLine($sticker, null, 1)], eventId: $event))->id();
        $before = array_map($place, $stickers);
        $container->get(TakeStockCheckHandler::class)(new TakeStockCheck($event, array_map(static fn (string $sticker): CountedItem => new CountedItem($sticker, null, 97), $stickers)));
        $after = array_map($place, $stickers);
        $container->get('doctrine')->getManager()->clear();
        $queries = $container->get('doctrine.debug_data_holder');
        $queries->reset();

        $this->delete([...$before, ...$after]);

        return \count(array_filter($queries->getData()['default'] ?? [], static fn (array $query): bool => \is_string($query['sql']) && str_starts_with($query['sql'], 'SELECT')));
    }

    /**
     * @return list<string>
     */
    private function placeOrders(int $count): array
    {
        $container = self::getContainer();
        $sticker = (string) self::createProduct('Sticker', 400);
        $container->get(RestockHandler::class)(new Restock($sticker, null, 10, 1_000));
        $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-14')));
        $ids = [];
        for ($i = 0; $i < $count; ++$i) {
            $ids[] = (string) $container->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 12:00'), [new RequestedLine($sticker, null, 1)]))->id();
        }

        return $ids;
    }
}
