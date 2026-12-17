<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock\Application;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Order\Application\AddOrderSupplies\AddOrderSupplies;
use App\Order\Application\AddOrderSupplies\AddOrderSuppliesHandler;
use App\Order\Application\DeleteOrder\DeleteOrderHandler;
use App\Order\Application\GetOrder\GetOrderHandler;
use App\Order\Application\MergeOrders\MergeOrdersHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RefundOrder\RefundOrderHandler;
use App\Order\Application\RemoveOrderSupply\RemoveOrderSupplyHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Application\MoveVariant\MoveVariant;
use App\Product\Application\MoveVariant\MoveVariantHandler;
use App\Product\Domain\ProductKind;
use App\Sales\Application\OfferSupplies\OfferSuppliesHandler;
use App\Sales\Domain\SalesChannelRepository;
use App\Stock\Application\ListStockChecks\ListStockChecksHandler;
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

final class DeletingAfterAnInventoryTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private string $event;
    private string $sticker;
    private string $sleeve;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        $container = self::getContainer();
        $this->event = (string) $container->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-14')));
        $this->sticker = self::createProduct('Sticker', 400);
        $container->get(RestockHandler::class)(new Restock($this->sticker, null, 10, 1_000));
        $this->sleeve = (string) $container->get(CreateProductHandler::class)(new CreateProduct('Pochette', 0, kind: ProductKind::Supply));
        $container->get(RestockHandler::class)(new Restock($this->sleeve, null, 100, 500));
        $container->get(OfferSuppliesHandler::class)((string) $container->get(SalesChannelRepository::class)->main()->id(), [$this->sleeve]);
    }

    public function testDeletingAnOrderTheInventoryAlreadyReflectsGivesNothingBack(): void
    {
        $order = $this->place(1);
        $this->takeInventory($this->sticker, 0);

        $this->delete($order);

        self::assertSame(0, $this->onHand($this->sticker));
    }

    public function testDeletingAnOrderPlacedAfterTheInventoryGivesItsUnitsBack(): void
    {
        $this->takeInventory($this->sticker, 10);
        $order = $this->place(3);

        $this->delete($order);

        self::assertSame(10, $this->onHand($this->sticker));
    }

    public function testDeletingAnOrderThatExplainedAGapMakesTheGapUnexplainedAgain(): void
    {
        $this->takeInventory($this->sticker, 6);
        $order = $this->place(3);
        self::assertSame([6, 1], [$this->onHand($this->sticker), $this->unexplained()]);

        $this->delete($order);

        self::assertSame([6, 4], [$this->onHand($this->sticker), $this->unexplained()]);
    }

    public function testDeletingAnOrderThatExplainedPartOfItsUnitsGivesTheRestBack(): void
    {
        $this->takeInventory($this->sticker, 8);
        $order = $this->place(5);
        self::assertSame([5, 0], [$this->onHand($this->sticker), $this->unexplained()]);

        $this->delete($order);

        self::assertSame([8, 2], [$this->onHand($this->sticker), $this->unexplained()]);
    }

    public function testDeletingARefundedOrderAfterAnInventoryChangesNothing(): void
    {
        $order = $this->place(2);
        self::getContainer()->get(RefundOrderHandler::class)($order);
        $this->takeInventory($this->sticker, 9);

        $this->delete($order);

        self::assertSame(9, $this->onHand($this->sticker));
    }

    public function testDeletingAnOrderRefundedAfterTheInventoryTakesItsReturnOut(): void
    {
        $order = $this->place(2);
        $this->takeInventory($this->sticker, 9);
        self::getContainer()->get(RefundOrderHandler::class)($order);
        self::assertSame(11, $this->onHand($this->sticker));

        $this->delete($order);

        self::assertSame(9, $this->onHand($this->sticker));
    }

    public function testTakingSuppliesOffAnOrderTheInventoryAlreadyReflectsGivesNothingBack(): void
    {
        $order = $this->place(1);
        $this->addSleeves($order, 4);
        $this->takeInventory($this->sleeve, 90);

        self::getContainer()->get(RemoveOrderSupplyHandler::class)($order, self::getContainer()->get(GetOrderHandler::class)($order)->supplies[0]['id']);

        self::assertSame(90, $this->onHand($this->sleeve));
    }

    public function testDeletingAnOrderWhoseSuppliesTheInventoryReflectsGivesNothingBack(): void
    {
        $order = $this->place(1);
        $this->addSleeves($order, 4);
        $this->takeInventory($this->sleeve, 90);

        $this->delete($order);

        self::assertSame(90, $this->onHand($this->sleeve));
    }

    public function testSuppliesThatExplainedAGapGoBackToTheGapWhenTheOrderIsDeleted(): void
    {
        $order = $this->place(1);
        $this->takeInventory($this->sleeve, 90);
        $this->addSleeves($order, 4);
        self::assertSame(90, $this->onHand($this->sleeve));

        $this->delete($order);

        self::assertSame([90, 10], [$this->onHand($this->sleeve), $this->consumed()]);
    }

    public function testTheInventoryOfAMovedVariantStillReflectsItsOrders(): void
    {
        $container = self::getContainer();
        $shirt = self::createProduct('T-shirt', 2_000, 900, ['S']);
        $hoodie = self::createProduct('Hoodie', 4_000, 1_500, ['M']);
        $container->get(RestockHandler::class)(new Restock($shirt, 'S', 5, 3_000));
        $container->get(RestockHandler::class)(new Restock($hoodie, 'M', 1, 1_500));
        $order = (string) $container->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 12:00'), [new RequestedLine($shirt, 'S', 2)]))->id();
        $container->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->event, [new CountedItem($shirt, 'S', 2)]));
        $container->get(MoveVariantHandler::class)(new MoveVariant($shirt, 'S', $hoodie, null, 'M'));

        $this->delete($order);

        self::assertSame(3, $this->onHand($hoodie, 'M'));
    }

    public function testDeletingAMergedOrderAfterAnInventoryStillGivesNothingBack(): void
    {
        $container = self::getContainer();
        $pin = self::createProduct('Pin', 300);
        $container->get(RestockHandler::class)(new Restock($pin, null, 10, 500));
        $kept = $this->place(1);
        $absorbed = (string) $container->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 12:00'), [new RequestedLine($pin, null, 1)]))->id();
        $this->addSleeves($absorbed, 4);
        $container->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->event, [new CountedItem($this->sticker, null, 0), new CountedItem($pin, null, 0), new CountedItem($this->sleeve, null, 90)]));

        $container->get(MergeOrdersHandler::class)($kept, $absorbed);
        $this->delete($kept);

        self::assertSame([0, 0, 90], [$this->onHand($this->sticker), $this->onHand($pin), $this->onHand($this->sleeve)]);
    }

    private function place(int $quantity): string
    {
        return (string) self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2030-03-14 12:00'), [new RequestedLine($this->sticker, null, $quantity)]))->id();
    }

    private function addSleeves(string $order, int $quantity): void
    {
        self::getContainer()->get(AddOrderSuppliesHandler::class)(new AddOrderSupplies([$order], [new RequestedLine($this->sleeve, null, $quantity)]));
    }

    private function takeInventory(string $productId, int $counted): void
    {
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($this->event, [new CountedItem($productId, null, $counted)]));
    }

    private function delete(string $order): void
    {
        self::getContainer()->get(DeleteOrderHandler::class)($order);
    }

    private function onHand(string $productId, ?string $variant = null): int
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        return self::getContainer()->get(StockRepository::class)->find(Ulid::fromString($productId), $variant)?->onHand() ?? 0;
    }

    private function unexplained(): int
    {
        return self::getContainer()->get(ListStockChecksHandler::class)($this->event)[0]->unexplainedUnits;
    }

    private function consumed(): int
    {
        return self::getContainer()->get(ListStockChecksHandler::class)($this->event)[0]->lines[0]['consumed'];
    }
}
