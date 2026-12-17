<?php

declare(strict_types=1);

namespace App\Stock\Application;

use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderLine;
use App\Order\Domain\OrderSupply;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Stock\Domain\StockCheck;
use App\Stock\Domain\StockCheckRepository;
use App\Stock\Domain\StockItem;
use App\Stock\Domain\StockLot;
use App\Stock\Domain\StockRepository;
use Symfony\Component\Uid\Ulid;

final readonly class StockKeeper
{
    public function __construct(
        private StockRepository $stock,
        private StockCheckRepository $checks,
        private ProductRepository $products,
        private WithdrawalUndoing $undoing,
    ) {
    }

    /**
     * @param list<OrderedItem>     $items
     * @param list<StockCheck>|null $checks
     *
     * @return list<OrderedItem>
     */
    public function withdraw(?Ulid $eventId, array $items, ?array $checks = null): array
    {
        $checks ??= $this->checksAt($eventId);

        return array_map(function (OrderedItem $ordered) use ($checks): OrderedItem {
            $item = $ordered->item;
            $productId = $item->productId;
            if (null === $productId) {
                return $ordered->costing(Money::zero());
            }
            $quantity = $ordered->quantity;
            $cost = Money::zero();
            $priced = false;

            foreach ($checks as $check) {
                $explained = $check->explain(new ItemKey($productId, $item->variant), $quantity);
                $quantity -= $explained->quantity;
                $cost = $cost->add($explained->cost);
                $priced = $priced || $explained->quantity > 0;
            }

            $explainedUnits = $ordered->quantity - $quantity;
            if ($quantity > 0) {
                $stock = $this->stock->for($this->products->get($productId), $item->variant);
                $priced = $priced || $stock->hasKnownUnitCost() || !$item->buyingPrice->isZero();
                $cost = $cost->add($stock->withdraw($quantity, $item->buyingPrice));
            }

            $ordered = $ordered->explaining($explainedUnits);

            return $priced ? $ordered->costing($cost) : $ordered;
        }, $items);
    }

    /**
     * @return list<StockCheck>
     */
    public function checksAt(?Ulid $eventId): array
    {
        return null === $eventId ? [] : $this->checks->ofEvent($eventId);
    }

    public function takeBack(Order $order, \DateTimeImmutable $returnedAt): void
    {
        foreach ($this->soldStock($order) as [$line, $stock]) {
            $stock->takeBack($line->quantity(), $line->cost(), $returnedAt, $order->id());
        }
    }

    public function cancelSale(Order $order): void
    {
        $checks = $this->checksAt($order->eventId());
        foreach ($this->soldStock($order) as [$line, $stock]) {
            $this->cancelLine($order, $line, $stock, $checks);
        }
        foreach ($order->supplies() as $supply) {
            $this->giveBack($order, $supply);
        }
    }

    public function giveBack(Order $order, OrderSupply $supply): void
    {
        $product = $this->products->find($supply->productId());
        if (null !== $product && $product->sells($supply->variant())) {
            ($this->undoing)($this->stock->for($product, $supply->variant()), new ItemKey($supply->productId(), $supply->variant()), $supply->withdrawnAt(), $supply->quantity(), $supply->explained(), $this->checksAt($order->eventId()));
        }
    }

    /**
     * @param list<StockCheck> $checks
     */
    private function cancelLine(Order $order, OrderLine $line, StockItem $stock, array $checks): void
    {
        $key = new ItemKey($stock->product()->id(), $stock->variant());
        $returned = array_find($stock->lots(), static fn (StockLot $lot): bool => $lot->isReturnOf($order->id()));
        if (null === $returned || !$this->checks->countedAfter($returned->id(), $key)) {
            $stock->cancelReturnOf($order->id());
        }
        ($this->undoing)($stock, $key, $line->withdrawnAt(), $line->quantity(), $line->explained(), $checks);
    }

    /**
     * @return list<array{OrderLine, StockItem}>
     */
    private function soldStock(Order $order): array
    {
        $sold = [];
        foreach ($order->lines() as $line) {
            $productId = $line->productId();
            $product = null === $productId ? null : $this->products->find($productId);
            if (null !== $product && $product->sells($line->variant())) {
                $sold[] = [$line, $this->stock->for($product, $line->variant())];
            }
        }

        return $sold;
    }

    public function followVariants(Product $product): void
    {
        $this->follow($product, $this->stock->ofProduct($product->id()));
    }

    /**
     * @param list<Product> $products
     */
    public function followVariantsOf(array $products): void
    {
        $items = $this->stock->ofProducts(array_map(static fn (Product $product): Ulid => $product->id(), $products));
        foreach ($products as $product) {
            $this->follow($product, $items[(string) $product->id()] ?? []);
        }
    }

    /**
     * @param list<StockItem> $items
     */
    private function follow(Product $product, array $items): void
    {
        foreach ($items as $item) {
            if ($product->sells($item->variant())) {
                continue;
            }
            if ($this->switchedBetweenUniqueAndVariants($product, $item->variant())) {
                $this->stock->for($product, $product->variants()[0] ?? null)->absorb($item);
            }
            $this->stock->remove($item);
        }
    }

    public function move(Product $source, ?string $variant, Product $target, ?string $targetVariant): void
    {
        $from = $this->stock->find($source->id(), $variant);
        if (null === $from) {
            return;
        }

        $this->stock->for($target, $targetVariant)->absorb($from);
        $this->stock->remove($from);
        $moved = new ItemKey($target->id(), $targetVariant);
        foreach ($this->checks->ofItem(new ItemKey($source->id(), $variant)) as $check) {
            $check->reassign(new ItemKey($source->id(), $variant), $moved);
        }
    }

    private function switchedBetweenUniqueAndVariants(Product $product, ?string $variant): bool
    {
        return (null === $variant) === $product->hasVariants();
    }
}
