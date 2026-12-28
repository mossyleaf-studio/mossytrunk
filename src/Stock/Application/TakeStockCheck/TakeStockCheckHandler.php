<?php

declare(strict_types=1);

namespace App\Stock\Application\TakeStockCheck;

use App\Event\Domain\ConfirmedEvents;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use App\Stock\Domain\StockCheck;
use App\Stock\Domain\StockCheckRepository;
use App\Stock\Domain\StockCount;
use App\Stock\Domain\StockItem;
use App\Stock\Domain\StockRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class TakeStockCheckHandler
{
    public function __construct(
        private ConfirmedEvents $confirmedEvents,
        private ProductRepository $products,
        private StockRepository $stock,
        private StockCheckRepository $checks,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(TakeStockCheck $command): Ulid
    {
        $event = $this->confirmedEvents->get(Ulid::fromString($command->eventId));
        $products = $this->products->getMany(array_map(static fn (CountedItem $counted): Ulid => Ulid::fromString($counted->productId), $command->items));
        $items = $this->stock->forEach(array_map(static fn (Product $product, CountedItem $counted): array => [$product, $counted->variant], $products, $command->items));
        $counts = array_map(static fn (StockItem $item, CountedItem $counted): StockCount => new StockCount($item, $counted->counted, $item->product()->buyingPrice()), $items, $command->items);

        $check = StockCheck::take($event->workspace(), $event->id(), $this->clock->now(), $counts);
        $this->checks->add($check);
        $this->transaction->saveChanges();

        return $check->id();
    }
}
