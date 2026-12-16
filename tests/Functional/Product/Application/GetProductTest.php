<?php

declare(strict_types=1);

namespace App\Tests\Functional\Product\Application;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Event\Application\UpdateEvent\UpdateEvent;
use App\Event\Application\UpdateEvent\UpdateEventHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Product\Application\GetProduct\GetProductHandler;
use App\Product\Application\GetProduct\ProductDetailView;
use App\Product\Application\SetChannelPrice\SetChannelPriceHandler;
use App\Product\Application\UpdateProduct\UpdateProduct;
use App\Product\Application\UpdateProduct\UpdateProductHandler;
use App\Reporting\Application\ProductMovement;
use App\Sales\Application\CreateChannel\CreateChannelHandler;
use App\Sales\Domain\ChannelKind;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;
use App\Stock\Application\TakeStockCheck\CountedItem;
use App\Stock\Application\TakeStockCheck\TakeStockCheck;
use App\Stock\Application\TakeStockCheck\TakeStockCheckHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

final class GetProductTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    public function testLossMovementFollowsTheEventsCurrentName(): void
    {
        self::actAsMemberOf();
        $productId = self::createProduct('Sticker', 400);
        $eventId = (string) self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Japan Expo', 'Villepinte', new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')));
        self::getContainer()->get(RestockHandler::class)(new Restock($productId, null, 10, 1_000));
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($eventId, [new CountedItem($productId, null, 6)]));
        self::getContainer()->get(UpdateEventHandler::class)(new UpdateEvent($eventId, 'Japan Expo 2026', 'Paris Nord', new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')));
        self::getContainer()->get('doctrine')->getManager()->clear();

        $view = self::getContainer()->get(GetProductHandler::class)($productId);

        $losses = array_values(array_filter($view->movements, static fn (ProductMovement $movement): bool => 'loss' === $movement->kind));
        self::assertCount(1, $losses);
        self::assertSame('Japan Expo 2026', $losses[0]->label);
        self::assertSame('/events/'.$eventId, $losses[0]->link);
    }

    public function testTheSaleMovementShowsItsEventsCurrentName(): void
    {
        self::actAsMemberOf();
        $productId = self::createProduct('Sticker', 400);
        $eventId = (string) self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Japan Expo', 'Villepinte', new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')));
        self::getContainer()->get(RestockHandler::class)(new Restock($productId, null, 10, 1_000));
        self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2026-07-10 15:00', new \DateTimeZone('Europe/Paris')), [new RequestedLine($productId, null, 3)]));
        self::getContainer()->get(UpdateEventHandler::class)(new UpdateEvent($eventId, 'Japan Expo 2026', 'Villepinte', new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')));
        self::getContainer()->get('doctrine')->getManager()->clear();

        self::assertSame('Japan Expo 2026', self::saleLabel(self::getContainer()->get(GetProductHandler::class)($productId)));
    }

    public function testASaleWithoutAnEventKeepsItsSourceLabel(): void
    {
        self::actAsMemberOf();
        $productId = self::createProduct('Sticker', 400);
        $gifts = (string) self::getContainer()->get(CreateChannelHandler::class)('Cadeaux', ChannelKind::Direct, null);
        self::getContainer()->get(SetChannelPriceHandler::class)($productId, $gifts, 0);
        self::getContainer()->get(RestockHandler::class)(new Restock($productId, null, 10, 1_000));
        self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2026-07-10 15:00', new \DateTimeZone('Europe/Paris')), [new RequestedLine($productId, null, 3)], [], null, $gifts));
        self::getContainer()->get('doctrine')->getManager()->clear();

        self::assertSame(self::getContainer()->get(TranslatorInterface::class)->trans('order.source.manual', [], 'messages'), self::saleLabel(self::getContainer()->get(GetProductHandler::class)($productId)));
    }

    public function testProductPageGathersStockMovementsAndPriceHistory(): void
    {
        self::actAsMemberOf();
        $productId = self::createProduct('Sticker', 400);
        $eventId = (string) self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Japan Expo', 'Villepinte', new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')));
        self::getContainer()->get(RestockHandler::class)(new Restock($productId, null, 10, 1_000));
        self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable('2026-07-10 15:00', new \DateTimeZone('Europe/Paris')), [new RequestedLine($productId, null, 3)]));
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($eventId, [new CountedItem($productId, null, 6)]));
        self::getContainer()->get(UpdateProductHandler::class)(new UpdateProduct($productId, 'Sticker', 450, []));
        self::getContainer()->get('doctrine')->getManager()->clear();

        $view = self::getContainer()->get(GetProductHandler::class)($productId);

        self::assertSame(450, $view->product->sellingPrice);
        self::assertSame(100, $view->product->buyingPrice);
        self::assertSame(6, $view->product->onHand);
        self::assertSame(3, $view->unitsSoldEver);
        self::assertSame([450, 400], array_column($view->priceHistory, 'price'));
        self::assertEqualsCanonicalizing(['purchase', 'sale', 'loss'], array_column($view->movements, 'kind'));
        self::assertSame(6, array_sum(array_column($view->movements, 'quantity')));
        self::assertNull($view->design);
    }

    private static function saleLabel(ProductDetailView $view): ?string
    {
        return array_values(array_filter($view->movements, static fn (ProductMovement $movement): bool => 'sale' === $movement->kind))[0]->label ?? null;
    }
}
