<?php

declare(strict_types=1);

namespace MossytrunkInvariants\History;

use App\Order\Domain\Basket;
use App\Order\Domain\ImportedReceipt;
use App\Purchasing\Application\SupplierOrderStock;
use App\Order\Application\MissingCosts;
use App\Order\Application\RevisedLotCosts;
use App\Shared\Domain\CostLabel;
use App\Order\Domain\Taking;
use App\Stock\Application\MovedTakings;
use App\Stock\Application\SaleStock;
use App\Stock\Application\TakingsRemoval;
use App\Stock\Application\VariantStock;
use App\Stock\Domain\ItemHistory;
use App\Stock\Domain\Movement;
use App\Stock\Domain\StockCheckLine;
use App\Event\Domain\Event;
use App\Identity\Domain\Workspace;
use App\Order\Domain\EventReference;
use App\Order\Domain\Exception\OrdersNotMergeable;
use App\Order\Domain\NoChannelCharges;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderMerge;
use App\Order\Domain\OrderRepository;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Product\Domain\Category;
use App\Purchasing\Domain\PurchasedItem;
use App\Purchasing\Domain\Supplier;
use App\Purchasing\Domain\SupplierOrder;
use App\Purchasing\Domain\SupplierOrderLine;
use App\Sales\Domain\SalesChannel;
use App\Shared\Domain\DateRange;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Stock\Domain\LotOrigin;
use App\Stock\Domain\StockCheck;
use App\Stock\Domain\StockCheckRepository;
use App\Stock\Domain\StockCount;
use App\Stock\Domain\StockItem;
use App\Stock\Domain\StockLot;
use App\Stock\Domain\StockRepository;
use Symfony\Component\Uid\Ulid;

final class Shelf
{
    private const array ITEMS = ['sticker' => ['sticker', null], 'shirt S' => ['shirt', 'S'], 'shirt M' => ['shirt', 'M'], 'print' => ['print', null], 'sleeve' => ['sleeve', null]];

    /** @var array<string, Product> */
    private array $products;

    /** @var array<string, StockItem> */
    private array $stock = [];

    /** @var array<string, Event> */
    private array $events;

    /** @var list<StockCheck> */
    private array $checks = [];

    /** @var array<int, Order> */
    public array $orders = [];

    /** @var array<int, true> */
    private array $countedSince = [];

    /** @var array<string, SupplierOrder> */
    private array $parcels = [];

    /** @var array<string, array<string, int>> */
    private array $received = [];

    /** @var array<string, int> */
    private array $expected = [];

    /** @var array<string, int> */
    private array $incoming = [];

    /** @var array<string, list<int>> */
    private array $came = [];

    /** @var array<string, true> */
    private array $moved = [];

    /** @var array<string, true> */
    private array $parcelled = [];

    private SalesChannel $channel;
    private SaleStock $keeper;
    private VariantStock $variants;
    private SupplierOrderStock $parcelStock;
    private Supplier $supplier;
    private \DateTimeImmutable $now;
    public bool $wentNegative = false;

    public function __construct(callable $stub)
    {
        $workspace = Workspace::create('Atelier', new \DateTimeImmutable('2026-06-01 10:00'));
        $category = Category::create($workspace, 'Divers', 'DIV');
        $this->products = [
            'sticker' => Product::create($workspace, 'STK', 'Sticker', Money::cents(400), $category, new \DateTimeImmutable('2026-06-01 10:00')),
            'shirt' => Product::create($workspace, 'TSH', 'T-shirt', Money::cents(2_000), $category, new \DateTimeImmutable('2026-06-01 10:00'), ['S', 'M']),
            'print' => Product::create($workspace, 'PRT', 'Print', Money::cents(1_000), $category, new \DateTimeImmutable('2026-06-01 10:00')),
            'sleeve' => Product::supply($workspace, 'SLV', 'Pochette', $category, new \DateTimeImmutable('2026-06-01 10:00')),
        ];
        $this->channel = SalesChannel::main($workspace, 'Marchés', new \DateTimeImmutable('2026-06-01 10:00'));
        $this->channel->offerSupplies([$this->products['sleeve']]);
        $this->events = [
            'Lyon' => Event::schedule($workspace, 'Lyon', 'Lyon', DateRange::fromDates(new \DateTimeImmutable('2026-07-09'), new \DateTimeImmutable('2026-07-12'))),
            'Lille' => Event::schedule($workspace, 'Lille', 'Lille', DateRange::fromDates(new \DateTimeImmutable('2026-08-09'), new \DateTimeImmutable('2026-08-12'))),
        ];
        $this->supplier = Supplier::create($workspace, 'Imprimeur');
        $this->now = new \DateTimeImmutable('2026-09-01 10:00');

        $byId = [];
        foreach ($this->products as $product) {
            $byId[(string) $product->id()] = $product;
        }
        $products = $stub(ProductRepository::class);
        $products->method('get')->willReturnCallback(static fn (Ulid $id): Product => $byId[(string) $id]);
        $products->method('findByIds')->willReturnCallback(static fn (array $ids): array => array_intersect_key($byId, array_flip(array_map('strval', $ids))));
        $products->method('find')->willReturnCallback(static fn (Ulid $id): ?Product => $byId[(string) $id] ?? null);
        $stock = $stub(StockRepository::class);
        $stock->method('for')->willReturnCallback(fn (Product $product, ?string $variant): StockItem => $this->stock[$this->nameOf($product, $variant)] ??= StockItem::open($product, $variant));
        $stock->method('find')->willReturnCallback(fn (Ulid $id, ?string $variant): ?StockItem => $this->stock[$this->nameOf($byId[(string) $id], $variant)] ?? null);
        $stock->method('remove')->willReturnCallback(function (StockItem $item): void {
            unset($this->stock[$this->nameOf($item->product(), $item->variant())]);
        });
        $stock->method('receivedFrom')->willReturnCallback(fn (Ulid $id): array => array_values(array_filter($this->stock, static fn (StockItem $item): bool => null !== $item->lotFrom($id))));
        $checks = $stub(StockCheckRepository::class);
        $checks->method('ofEvent')->willReturnCallback(fn (Ulid $id): array => array_reverse(array_values(array_filter($this->checks, static fn (StockCheck $check): bool => $check->eventId()->equals($id)))));
        $counting = fn (Ulid ...$ids): array => array_values(array_filter(array_reverse($this->checks), static fn (StockCheck $check): bool => array_any($check->lines(), static fn ($line): bool => array_any($ids, static fn (Ulid $id): bool => $line->productId()->equals($id)))));
        $checks->method('countingProduct')->willReturnCallback(static fn (Ulid $id): array => $counting($id));
        $checks->method('countingProducts')->willReturnCallback(static fn (array $ids): array => $counting(...$ids));
        $orders = $stub(OrderRepository::class);
        $orders->method('selling')->willReturnCallback(fn (): array => array_values($this->orders));
        $orders->method('using')->willReturnCallback(fn (): array => array_values($this->orders));
        $orders->method('placedAt')->willReturnCallback(fn (Ulid $id): array => array_values(array_filter($this->orders, static fn (Order $order): bool => true === $order->eventId()?->equals($id))));
        $this->keeper = new SaleStock($stock, $checks, $products, new TakingsRemoval($checks, $orders, $stock, $products));
        $this->variants = new VariantStock($stock, $checks, new MovedTakings($stock, $orders));
        $this->parcelStock = new SupplierOrderStock($products, $stock, new MissingCosts($orders), new RevisedLotCosts($orders));
    }

    /**
     * @return list<string>
     */
    public static function items(): array
    {
        return array_keys(self::ITEMS);
    }

    /**
     * @param array<mixed> $step
     */
    public function apply(array $step): void
    {
        $this->now = $this->now->modify('+1 minute');
        match ($step[0]) {
            'restock' => $this->restock($step[1], $step[2], $step[3]),
            'receive parcel' => $this->receiveParcel($step[1], $step[2], $step[3]),
            'correct parcel' => $this->correctParcel($step[1], $step[2], $step[3], $step[4]),
            'merge parcels' => $this->mergeParcels($step[1], $step[2]),
            'place' => $this->place($step[1], $step[2], $step[3], $step[4]),
            'use sleeves on' => $this->useSleeves($step[1], $step[2]),
            'take the sleeves off' => $this->takeSleevesOff($step[1]),
            'refund' => $this->refund($step[1]),
            'merge orders' => $this->mergeOrders($step[1], $step[2]),
            'delete' => $this->delete($step[1]),
            'delete together' => $this->delete(...$step[1]),
            'reprice' => $this->reprice($step[1], $step[2]),
            'count' => $this->takeCount($step[1], $step[2], $step[3], $step[4] ?? null, $step[5] ?? 0),
            'class the gap' => $this->classTheGap($step[1], $step[2]),
            'move' => $this->move($step[1], $step[2]),
        };
        foreach ($this->stock as $item) {
            $this->wentNegative = $this->wentNegative || $item->isNegative();
        }
    }

    public function problem(): ?string
    {
        foreach ($this->stock as $name => $item) {
            $remaining = 0;
            foreach ($item->lots() as $lot) {
                if ($lot->remaining() < 0 || $lot->remaining() > $lot->quantity()) {
                    return "a lot of {$lot->quantity()} × {$name} has {$lot->remaining()} left";
                }
                $remaining += $lot->remaining();
            }
            if ($remaining !== max(0, $item->onHand())) {
                return "{$name}: {$item->onHand()} on hand, but {$remaining} left in its lots";
            }
            if ($item->onHand() !== ($this->expected[$name] ?? 0)) {
                return "{$name}: {$item->onHand()} on hand, ".($this->expected[$name] ?? 0).' by adding up what came in and went out';
            }
        }

        return null;
    }

    public function costProblem(): ?string
    {
        $spent = Money::zero();
        $left = Money::zero();
        foreach ($this->stock as $item) {
            $spent = $spent->add(Money::sum(array_map(static fn (StockLot $lot): Money => $lot->totalCost(), $item->lots())));
            $left = $left->add($item->remainingValue());
            $younger = false;
            foreach ($item->lots() as $lot) {
                if ($younger && $lot->remaining() < $lot->quantity()) {
                    return 'units were sold from a lot while an older one was not finished';
                }
                $younger = $younger || !$lot->isExhausted();
            }
        }
        $sold = Money::sum(array_map(static fn (Order $order): Money => $order->figures()->costOfGoods()->add($order->figures()->suppliesCost()), $this->orders));
        if (!$spent->equals($sold->add($left))) {
            return "{$spent->amount()} cents paid for the stock, but {$sold->amount()} cents of sold units + {$left->amount()} cents of units left";
        }

        return null;
    }

    /**
     * @return array<string, array{int, list<string>}>
     */
    public function contents(bool $lots): array
    {
        $contents = [];
        foreach (self::items() as $name) {
            $item = $this->stock[$name] ?? null;
            $contents[$name] = [$item?->onHand() ?? 0, $lots ? array_map(static fn (StockLot $lot): string => "{$lot->remaining()}/{$lot->quantity()} {$lot->origin()->value}", $item?->lots() ?? []) : []];
        }

        return $contents;
    }

    public function wasCountedAfter(int $order): bool
    {
        return isset($this->countedSince[$order]);
    }

    private function nameOf(Product $product, ?string $variant): string
    {
        return array_search([array_search($product, $this->products, true), $variant], self::ITEMS, true);
    }

    private function item(string $name): StockItem
    {
        [$product, $variant] = self::ITEMS[$name];

        return $this->stock[$name] ??= StockItem::open($this->products[$product], $variant);
    }

    private function book(string $name, int $units): void
    {
        $this->expected[$name] = ($this->expected[$name] ?? 0) + $units;
    }

    private function comeIn(string $name, int $units): void
    {
        $this->incoming[$name] = ($this->incoming[$name] ?? 0) + $units;
    }

    private function restock(string $name, int $quantity, int $paid): void
    {
        if (!$this->isOffered($name)) {
            return;
        }
        $this->item($name)->receive($quantity, Money::cents($paid), LotOrigin::Purchase, $this->now);
        $this->book($name, $quantity);
        $this->comeIn($name, $quantity);
    }

    /**
     * @param array<string, int> $units
     */
    private function receiveParcel(string $parcel, array $units, int $paid): void
    {
        $units = array_filter($units, $this->isOffered(...), \ARRAY_FILTER_USE_KEY);
        if (isset($this->parcels[$parcel]) || [] === $units) {
            return;
        }
        $order = SupplierOrder::place("FRN-{$parcel}", $this->supplier, $this->now, $this->purchased($units, $paid));
        $order->receive(array_combine(array_map(static fn (SupplierOrderLine $line): string => (string) $line->id(), $order->lines()), array_values($units)), $this->now);
        $this->parcels[$parcel] = $order;
        $this->parcelStock->follow($order);
        $this->bookParcel($parcel, $units);
    }

    private function correctParcel(string $parcel, string $name, int $received, int $paid): void
    {
        $units = $this->received[$parcel] ?? [];
        if (!isset($units[$name]) || array_any(array_keys($units), fn (string $each): bool => !$this->isOffered($each))) {
            return;
        }
        $units[$name] = $received;
        $this->parcels[$parcel]->revise($this->supplier, $this->now, $this->purchased($units, $paid));
        $this->parcelStock->follow($this->parcels[$parcel]);
        $this->bookParcel($parcel, $units);
    }

    private function mergeParcels(string $parcel, string $absorbed): void
    {
        if ($parcel === $absorbed || !isset($this->parcels[$parcel], $this->parcels[$absorbed])) {
            return;
        }
        $this->parcels[$parcel]->absorb($this->parcels[$absorbed]);
        $this->parcelStock->moveInto($this->parcels[$absorbed], $this->parcels[$parcel]);
        foreach ($this->received[$absorbed] as $name => $units) {
            $this->received[$parcel][$name] = ($this->received[$parcel][$name] ?? 0) + $units;
        }
        unset($this->parcels[$absorbed], $this->received[$absorbed]);
    }

    /**
     * @param array<string, int> $units
     *
     * @return list<PurchasedItem>
     */
    private function purchased(array $units, int $paid): array
    {
        return array_map(fn (string $name, int $received): PurchasedItem => new PurchasedItem($this->products[self::ITEMS[$name][0]]->sellable(self::ITEMS[$name][1]), max(1, $received), Money::cents($paid), $received), array_keys($units), array_values($units));
    }

    /**
     * @param array<string, int> $units
     */
    private function bookParcel(string $parcel, array $units): void
    {
        foreach ($units as $name => $received) {
            $this->book($name, $received - ($this->received[$parcel][$name] ?? 0));
            $this->comeIn($name, $received - ($this->received[$parcel][$name] ?? 0));
            $this->parcelled[$name] = true;
        }
        $this->received[$parcel] = $units;
    }

    private function isOffered(string $name): bool
    {
        [$product, $variant] = self::ITEMS[$name];

        return null === $variant || $this->products[$product]->sells($variant);
    }

    private function place(int $number, ?string $event, string $name, int $quantity): void
    {
        if (isset($this->orders[$number]) || 'sleeve' === $name) {
            return;
        }
        [$product, $variant] = self::ITEMS[$name];
        if (!$this->isOffered($name)) {
            return;
        }
        $before = $this->unexplained($event, $name);
        $items = $this->keeper->withdraw(null === $event ? null : $this->events[$event]->id(), [new OrderedItem($this->products[$product]->sellable($variant), $quantity)]);
        $explained = $before - $this->unexplained($event, $name);
        $this->book($name, $explained - $quantity);
        $at = null === $event ? null : $this->events[$event]->period()->start();
        $this->orders[$number] = null === $event
            ? Order::imported("CMD-{$number}", $this->channel->workspace(), null, null, $items, new ImportedReceipt('website', "W-{$number}", "W-{$number}", $this->now, Money::cents(1_000_000), Money::zero(), null, null, [], 'Remise', CostLabel::of('Frais')), [])
            : Order::place("CMD-{$number}", $this->events[$event]->workspace(), new EventReference($this->events[$event]->id(), $this->events[$event]->name(), $this->events[$event]->period()), new \DateTimeImmutable('Lyon' === $event ? '2026-07-10 12:00' : '2026-08-10 12:00'), new Basket($items), $this->channel->id(), []);
        if ($explained > 0) {
            $this->countedSince[$number] = true;
        }
    }

    public function unexplained(?string $event, string $name): int
    {
        $units = 0;
        foreach ($this->checks as $check) {
            foreach ($check->lines() as $line) {
                if (null !== $event && $check->eventId()->equals($this->events[$event]->id()) && $line->isFor(new ItemKey($this->item($name)->product()->id(), $this->item($name)->variant()))) {
                    $units += $line->flagged() + $line->consumed();
                }
            }
        }

        return $units;
    }

    private function useSleeves(int $number, int $quantity): void
    {
        $order = $this->orders[$number] ?? null;
        if (null === $order || $order->lifecycle()->isRefunded() || null === $order->channelId()) {
            return;
        }
        $event = array_search((string) $order->eventId(), array_map(static fn (Event $event): string => (string) $event->id(), $this->events), true);
        $before = $this->unexplained($event, 'sleeve');
        foreach ($this->keeper->withdraw($order->eventId(), [new OrderedItem($this->products['sleeve']->sellable(null), $quantity)]) as $used) {
            $order->supplySet()->add($used->item, $used->quantity, $used->cost());
        }
        $explained = $before - $this->unexplained($event, 'sleeve');
        $this->book('sleeve', $explained - $quantity);
        if ($explained > 0) {
            $this->countedSince[$number] = true;
        }
    }

    private function takeSleevesOff(int $number): void
    {
        $order = $this->orders[$number] ?? null;
        if (null === $order || $order->lifecycle()->isRefunded() || [] === $order->supplySet()->items()) {
            return;
        }
        $supply = $order->supplySet()->remove($order->supplySet()->items()[0]->id());
        $this->keeper->giveBack($order->eventId(), $supply);
        $this->book('sleeve', $supply->quantity());
    }

    private function refund(int $number): void
    {
        $order = $this->orders[$number] ?? null;
        if (null === $order || $order->lifecycle()->isRefunded()) {
            return;
        }
        $order->refund($this->now);
        $this->keeper->takeBack($order, $this->now);
        foreach ($order->lines() as $line) {
            $name = $this->nameOf($this->productOf($line->productId()), $line->variant());
            $this->book($name, $line->quantity());
            $this->comeIn($name, $line->quantity());
        }
    }

    private function mergeOrders(int $number, int $other): void
    {
        $kept = $this->orders[$number] ?? null;
        $absorbed = $this->orders[$other] ?? null;
        if (null === $kept || null === $absorbed) {
            return;
        }
        try {
            new OrderMerge()->absorb($kept, $absorbed, new NoChannelCharges());
        } catch (OrdersNotMergeable) {
            return;
        }
        unset($this->orders[$other]);
    }

    private function delete(int ...$numbers): void
    {
        $gone = array_values(array_intersect_key($this->orders, array_flip($numbers)));
        if ([] === $gone) {
            return;
        }
        $this->keeper->cancelSales(...$gone);
        foreach ($gone as $order) {
            foreach ($order->lifecycle()->isRefunded() ? [] : $order->lines() as $line) {
                $this->book($this->nameOf($this->productOf($line->productId()), $line->variant()), $line->quantity());
            }
            foreach ($order->supplySet()->items() as $supply) {
                $this->book('sleeve', $supply->quantity());
            }
        }
        $this->orders = array_diff_key($this->orders, array_flip($numbers));
    }

    private function reprice(string $name, int $price): void
    {
        [$product, $variant] = self::ITEMS[$name];
        if ($this->isOffered($name)) {
            $this->products[$product]->prices()->record(Money::cents($price), $this->now, $this->now, null);
        }
    }

    /**
     * @return list<array{string, string, int, int}>
     */
    public function inventories(): array
    {
        $lines = [];
        foreach ($this->checks as $number => $check) {
            foreach ($check->lines() as $line) {
                $lines[] = ["inventory {$number}", $this->nameOf($this->productOf($line->productId()), $line->variant()), $line->expected(), $line->flagged() + $line->consumed()];
            }
        }
        sort($lines);

        return $lines;
    }

    public function wasMovedOrParcelled(string $name): bool
    {
        return isset($this->moved[$name]) || isset($this->parcelled[$name]) || array_any($this->checks, fn (StockCheck $check): bool => array_any($check->lines(), fn (StockCheckLine $line): bool => $this->nameOf($this->productOf($line->productId()), $line->variant()) === $name));
    }

    public function workedOutProblem(): ?string
    {
        $recorded = [$this->contents(true), $this->inventories()];
        foreach ($this->stock as $name => $item) {
            $key = new ItemKey($item->product()->id(), $item->variant());
            $lines = [];
            foreach ($this->checks as $check) {
                array_push($lines, ...array_values(array_filter($check->lines(), static fn (StockCheckLine $line): bool => $line->isFor($key))));
            }
            $history = new ItemHistory($lines, $item->onHand());
            $movements = $this->movements($key);
            $problem = isset($this->moved[$name]) ? null : $this->cameInProblem($name, $lines, $history->cameIn($movements));
            if (null !== $problem) {
                return $problem;
            }
            $worked = $history->without($movements, []);
            foreach ($worked['lines'] as [$line, $expected, $unexplained]) {
                $line->record($expected, $unexplained);
            }
            $item->record($worked['onHand'], []);
        }
        $after = [$this->contents(true), $this->inventories()];

        return $recorded == $after ? null : 'recorded '.json_encode($recorded).', worked out '.json_encode($after);
    }

    /**
     * @param list<StockCheckLine> $lines
     * @param list<int>            $cameIn
     */
    private function cameInProblem(string $name, array $lines, array $cameIn): ?string
    {
        $read = [];
        foreach ($cameIn as $index => $units) {
            $read[] = $units - (0 === $index ? 0 : $lines[$index - 1]->counted());
        }
        $real = [...$this->came[$name] ?? [], $this->incoming[$name] ?? 0];

        return $read === $real ? null : "{$name}: ".json_encode($real).' came in, but '.json_encode($read).' is read';
    }

    /**
     * @return list<Movement>
     */
    private function movements(ItemKey $key): array
    {
        $movements = [];
        foreach ($this->orders as $order) {
            foreach ([...$order->lines(), ...$order->supplySet()->items()] as $line) {
                if ($line->isFor($key)) {
                    array_push($movements, ...array_map(static fn (Taking $taking): Movement => new Movement($taking->takenWith, $taking->countedSince(), $taking->quantity, $taking->item, $order->eventId()), $line->takings()->entries()));
                }
            }
        }

        return $movements;
    }

    private function productOf(Ulid $id): Product
    {
        return array_find($this->products, static fn (Product $product): bool => $product->id()->equals($id));
    }

    private function takeCount(string $event, string $name, int $counted, ?string $other = null, int $otherCounted = 0): void
    {
        $counts = array_filter([$name => $counted, ...(null === $other ? [] : [$other => $otherCounted])], fn (int $units, string $each): bool => $this->isOffered($each), \ARRAY_FILTER_USE_BOTH);
        if ([] === $counts) {
            return;
        }
        $this->checks[] = StockCheck::take($this->events[$event]->workspace(), $this->events[$event]->id(), $this->now, array_map(fn (string $each, int $units): StockCount => new StockCount($this->item($each), $units, Money::cents(50)), array_keys($counts), $counts));
        foreach ($counts as $each => $units) {
            $this->expected[$each] = $units;
            $this->came[$each][] = $this->incoming[$each] ?? 0;
            $this->incoming[$each] = 0;
        }
        foreach ($this->orders as $number => $order) {
            $this->countedSince[$number] = true;
        }
    }

    private function classTheGap(string $event, string $name): void
    {
        if (!$this->isOffered($name)) {
            return;
        }
        $key = new ItemKey($this->item($name)->product()->id(), $this->item($name)->variant());
        foreach ($this->checks as $check) {
            foreach ($check->lines() as $line) {
                if ($check->eventId()->equals($this->events[$event]->id()) && $line->isFor($key) && $line->flagged() > 0) {
                    $check->dismiss($line->id());
                }
            }
        }
    }

    private function move(string $from, string $to): void
    {
        [$source, $variant] = self::ITEMS[$from];
        [$target, $targetVariant] = self::ITEMS[$to];
        if (!$this->isOffered($from)) {
            return;
        }
        $this->variants->move($this->products[$source], $variant, $this->products[$target], $targetVariant);
        foreach ($this->parcels as $parcel) {
            $parcel->moveItem(new ItemKey($this->products[$source]->id(), $variant), $this->products[$target]->sellable($targetVariant));
        }
        foreach ($this->orders as $order) {
            $order->discounts()->moveSales(new ItemKey($this->products[$source]->id(), $variant), $this->products[$target]->sellable($targetVariant));
        }
        $this->products[$source]->removeVariant($variant);
        $this->moved[$from] = $this->moved[$to] = true;
        $this->book($to, $this->expected[$from] ?? 0);
        $this->expected[$from] = 0;
    }
}
