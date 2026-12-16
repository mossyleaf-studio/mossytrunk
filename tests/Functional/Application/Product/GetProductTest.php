<?php

declare(strict_types=1);

namespace App\Tests\Functional\Application\Product;

use App\Application\Event\ScheduleEvent\ScheduleEvent;
use App\Application\Event\ScheduleEvent\ScheduleEventHandler;
use App\Application\Event\UpdateEvent\UpdateEvent;
use App\Application\Event\UpdateEvent\UpdateEventHandler;
use App\Application\Order\PlaceOrder\PlaceOrder;
use App\Application\Order\PlaceOrder\PlaceOrderHandler;
use App\Application\Order\RequestedLine;
use App\Application\Product\GetProduct\GetProductHandler;
use App\Application\Product\GetProduct\ProductDetailView;
use App\Application\Product\SetChannelPrice\SetChannelPriceHandler;
use App\Application\Product\UpdateProduct\UpdateProduct;
use App\Application\Product\UpdateProduct\UpdateProductHandler;
use App\Application\Reporting\ProductMovement;
use App\Application\Sales\CreateChannel\CreateChannelHandler;
use App\Application\Stock\Restock\Restock;
use App\Application\Stock\Restock\RestockHandler;
use App\Application\Stock\TakeStockCheck\CountedItem;
use App\Application\Stock\TakeStockCheck\TakeStockCheck;
use App\Application\Stock\TakeStockCheck\TakeStockCheckHandler;
use App\Domain\Sales\ChannelKind;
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
