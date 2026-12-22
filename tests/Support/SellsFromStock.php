<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Order\Application\PlaceOrder\PlaceOrder;
use App\Order\Application\PlaceOrder\PlaceOrderHandler;
use App\Order\Application\RequestedLine;
use App\Order\Domain\Order;
use App\Product\Application\CreateProduct\CreateProduct;
use App\Product\Application\CreateProduct\CreateProductHandler;
use App\Product\Application\CreateProductType\CreateProductTypeHandler;
use App\Product\Application\ListProducts\ListProductsHandler;
use App\Product\Application\ListProducts\ProductView;
use App\Product\Domain\ProductKind;
use App\Reporting\Application\ListEvents\EventSummaryView;
use App\Reporting\Application\ListEvents\ListEventsHandler;
use App\Stock\Application\ListStockChecks\ListStockChecksHandler;
use App\Stock\Application\Restock\Restock;
use App\Stock\Application\Restock\RestockHandler;

trait SellsFromStock
{
    use ActsAsUser;
    use CreatesProducts;

    private string $eventId;
    private string $sticker;
    private string $tshirt;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        $this->eventId = (string) self::getContainer()->get(ScheduleEventHandler::class)(
            new ScheduleEvent('Japan Expo', 'Villepinte', new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12')),
        );
        $this->sticker = (string) self::createProduct('Sticker', 400, 80, lowStockThreshold: 5);
        $this->tshirt = (string) self::createProduct('T-shirt', 2_000, 900, ['S', 'M']);
    }

    private function restock(string $productId, ?string $variant, int $quantity, int $totalPaid): void
    {
        self::getContainer()->get(RestockHandler::class)(new Restock($productId, $variant, $quantity, $totalPaid));
    }

    /**
     * @param list<RequestedLine> $lines
     */
    private function place(string $placedAt, array $lines): Order
    {
        return self::getContainer()->get(PlaceOrderHandler::class)(new PlaceOrder(new \DateTimeImmutable($placedAt, new \DateTimeZone('Europe/Paris')), $lines));
    }

    private function flyer(): string
    {
        return (string) self::getContainer()->get(CreateProductHandler::class)(new CreateProduct('Flyer', 0, typeId: (string) self::getContainer()->get(CreateProductTypeHandler::class)('Papeterie')->id(), kind: ProductKind::Supply));
    }

    private function product(string $id): ProductView
    {
        return array_values(array_filter(self::getContainer()->get(ListProductsHandler::class)(), static fn (ProductView $view): bool => $view->id === $id))[0];
    }

    private function event(): EventSummaryView
    {
        return array_values(array_filter(self::getContainer()->get(ListEventsHandler::class)(), fn (EventSummaryView $view): bool => $view->id === $this->eventId))[0];
    }

    /**
     * @return list<\App\Stock\Application\ListStockChecks\StockCheckView>
     */
    private function checks(): array
    {
        return self::getContainer()->get(ListStockChecksHandler::class)($this->eventId);
    }

    private function clear(): void
    {
        self::getContainer()->get('doctrine')->getManager()->clear();
    }
}
