<?php

declare(strict_types=1);

namespace App\Stock\Application\TakeStockCheck;

use App\Event\Domain\EventRepository;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use App\Stock\Domain\StockCheck;
use App\Stock\Domain\StockCheckRepository;
use App\Stock\Domain\StockCount;
use App\Stock\Domain\StockRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class TakeStockCheckHandler
{
    public function __construct(
        private EventRepository $events,
        private ProductRepository $products,
        private StockRepository $stock,
        private StockCheckRepository $checks,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(TakeStockCheck $command): Ulid
    {
        $event = $this->events->get(Ulid::fromString($command->eventId));
        $products = $this->products->findByIds(array_map(static fn (CountedItem $counted): Ulid => Ulid::fromString($counted->productId), $command->items));
        $counts = array_map(function (CountedItem $counted) use ($products): StockCount {
            $productId = Ulid::fromString($counted->productId);
            $product = $products[(string) $productId] ?? $this->products->get($productId);

            return new StockCount($this->stock->for($product, $counted->variant), $counted->counted, $product->buyingPrice());
        }, $command->items);

        $check = StockCheck::take($event->workspace(), $event->id(), $this->clock->now(), $counts);
        $this->checks->add($check);
        $this->transaction->saveChanges();

        return $check->id();
    }
}
