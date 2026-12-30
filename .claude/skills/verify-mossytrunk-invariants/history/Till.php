<?php

declare(strict_types=1);

namespace MossytrunkInvariants\History;

use App\Discount\Domain\DiscountRule;
use App\Discount\Domain\DiscountTrigger;
use App\Identity\Domain\Workspace;
use App\Order\Domain\Basket;
use App\Order\Domain\ChannelChargePolicy;
use App\Order\Domain\ImportedReceipt;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderLine;
use App\Order\Domain\Exception\OrdersNotMergeable;
use App\Order\Domain\OrderMerge;
use App\Order\Domain\OrderSupply;
use App\Product\Domain\Category;
use App\Product\Domain\Product;
use App\Sales\Domain\SalesChannel;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\ChannelCostKind;
use App\Shared\Domain\CostLabel;
use App\Shared\Domain\CoveredUnits;
use App\Shared\Domain\DiscountAction;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Shared\Domain\SellableItem;
use App\Stock\Domain\LotRevision;
use App\Tests\Support\Recorded;
use Symfony\Component\Uid\Ulid;

final class Till
{
    private const int ROUNDING_TOLERANCE_CENTS = 2;

    /** @var array<string, Product> */
    private array $products;

    /** @var list<DiscountRule> */
    private array $manual;

    private Ulid $automaticRule;
    private Workspace $workspace;
    private SalesChannel $channel;
    private \DateTimeImmutable $now;

    /** @var array<int, Order> */
    private array $orders = [];

    public function __construct()
    {
        $this->workspace = Workspace::create('Atelier', new \DateTimeImmutable('2026-06-01 10:00'));
        $category = Category::create($this->workspace, 'Divers', 'DIV');
        $this->products = [
            'sticker' => Product::create($this->workspace, 'STK', 'Sticker', Money::cents(399), $category, new \DateTimeImmutable('2026-06-01 10:00')),
            'print' => Product::create($this->workspace, 'PRT', 'Print', Money::cents(1_000), $category, new \DateTimeImmutable('2026-06-01 10:00')),
            'shirt' => Product::create($this->workspace, 'TSH', 'T-shirt', Money::cents(2_550), $category, new \DateTimeImmutable('2026-06-01 10:00')),
            'sleeve' => Product::supply($this->workspace, 'SLV', 'Pochette', $category, new \DateTimeImmutable('2026-06-01 10:00')),
        ];
        $this->channel = SalesChannel::open($this->workspace, 'Boutique', new \DateTimeImmutable('2026-06-01 10:00'));
        $this->channel->offerSupplies([$this->products['sleeve']]);
        $this->channel->addCost('Commission', ChannelCostKind::Percent, 650);
        $this->manual = [
            DiscountRule::create($this->workspace, 'Fidélité', [], DiscountAction::percentOff(1_000), null, DiscountTrigger::Manual),
            DiscountRule::create($this->workspace, 'Prix ami', [], DiscountAction::fixedPrice(Money::cents(800)), null, DiscountTrigger::Manual),
            DiscountRule::create($this->workspace, 'Cadeau', [], DiscountAction::percentOff(10_000), null, DiscountTrigger::Manual),
        ];
        $this->automaticRule = new Ulid();
        $this->now = new \DateTimeImmutable('2026-09-01 10:00');
    }

    /**
     * @param list<array<mixed>> $steps
     */
    public function problemAfter(array $steps): ?string
    {
        foreach ($steps as $step) {
            try {
                $problem = $this->apply($step);
            } catch (DomainException) {
                $problem = null;
            }
            foreach ($this->orders as $number => $order) {
                $problem ??= $this->wrongFigure($number, $order) ?? $this->overDiscounted($number, $order);
            }
            if (null !== $problem) {
                return $problem;
            }
        }

        return null;
    }

    private function wrongFigure(int $number, Order $order): ?string
    {
        $subtotal = Money::sum(array_map(static fn (OrderLine $line): Money => $line->unitPrice()->multiply($line->quantity()), $order->lines()));
        $discount = AppliedDiscount::total($order->appliedDiscounts());
        $figures = [
            'subtotal' => [$order->figures()->subtotal(), $subtotal],
            'discounts' => [$order->figures()->discountTotal(), $discount],
            'total' => [$order->figures()->total(), $subtotal->subtract($discount)->add($order->billing()->shipping())],
            'cost of goods' => [$order->figures()->costOfGoods(), Money::sum(array_map(static fn (OrderLine $line): Money => $line->cost(), $order->lines()))],
            'supplies cost' => [$order->figures()->suppliesCost(), Money::sum(array_map(static fn (OrderSupply $supply): Money => $supply->cost(), $order->supplySet()->items()))],
            'channel costs' => [$order->figures()->channelCosts(), Money::sum(array_map(static fn ($charge): Money => $charge->amount, $order->figures()->channelCharges()))->add($order->billing()->postage())],
            'discounts shared between the lines' => [Money::sum(array_map(static fn (OrderLine $line): Money => Recorded::discountOf($line), $order->lines())), $discount],
        ];
        foreach ($figures as $name => [$recorded, $real]) {
            if (!$recorded->equals($real)) {
                return "order {$number}: {$name} recorded as {$recorded->amount()} cents, {$real->amount()} by adding its lines up";
            }
        }

        return $discount->greaterThan($subtotal->add(Money::cents(self::ROUNDING_TOLERANCE_CENTS))) ? "order {$number}: {$discount->amount()} cents of discounts on {$subtotal->amount()} cents of goods" : null;
    }

    private function overDiscounted(int $number, Order $order): ?string
    {
        foreach ($order->lines() as $line) {
            $discount = Recorded::discountOf($line);
            if ($discount->greaterThan($line->total())) {
                return "order {$number}: {$line->label()} sold for {$line->total()->amount()} cents carries {$discount->amount()} cents of discounts";
            }
        }

        return null;
    }

    /**
     * @param array<mixed> $step
     */
    private function apply(array $step): ?string
    {
        $order = $this->orders[$step[1]] ?? null;
        if ('place' === $step[0]) {
            return $this->place(...\array_slice($step, 1));
        }
        if ('import' === $step[0]) {
            return $this->import(...\array_slice($step, 1));
        }
        if (null === $order) {
            return null;
        }
        $before = $order->figures()->total();

        return match ($step[0]) {
            'grant' => $this->quietly(fn () => $order->discounts()->grant($this->manual[$step[2]]->grantOn(...))),
            'withdraw' => $this->quietly(fn () => $order->discounts()->withdraw($this->manual[$step[2]]->id())),
            'identify' => $this->identify($order, $step[2], $step[3]),
            'mark outside the catalogue' => $this->markOutsideCatalogue($order),
            'split' => $this->split($order, $step[2], $step[3]),
            'merge' => $this->merge($step[1], $step[2]),
            'move sales' => $this->kept($before, $order, 'moving a product', fn () => $this->moveSales($order, $step[2], $step[3], $step[4])),
            'use supply' => $this->kept($before, $order, 'adding a supply', fn () => $order->supplySet()->add($this->products['sleeve']->sellable(null), $step[2], Money::cents(17 * $step[2]))),
            'take supply off' => $this->kept($before, $order, 'taking a supply off', fn () => [] === $order->supplySet()->items() ?: $order->supplySet()->remove($order->supplySet()->items()[0]->id())),
            'stamp' => $this->kept($before, $order, 'stamping', fn () => $order->stamp(Money::cents($step[2]))),
            'correct a lot' => $this->kept($before, $order, 'correcting a parcel', fn () => $order->recost(new ItemKey($this->products[$step[2]]->id(), null), (new LotRevision(Money::cents(1_000), 10, Money::cents($step[3]), 10))->newCostOf(...))),
            'fill costs' => $this->kept($before, $order, 'filling costs', fn () => $order->lineSet()->fillMissingCosts(new ItemKey($this->products[$step[2]]->id(), null), Money::cents($step[3]))),
            'cover discounts' => $this->kept($before, $order, 'covering discounts', fn () => $order->discounts()->cover([$this->automatic(Money::cents(1), $step[2])])),
            'charge' => $this->kept($before, $order, 'charging the channel costs', fn () => $order->recomputeCharges($this->charges())),
            'settle' => $this->settled($order, $step[2]),
            'refund' => $this->kept($before, $order, 'refunding', fn () => $order->refund($this->now)),
        };
    }

    private function settled(Order $order, int $charged): ?string
    {
        if ([] !== array_filter($order->appliedDiscounts(), static fn ($discount): bool => $discount->isManual())) {
            return null;
        }
        $order->discounts()->settleCharge(Money::cents($charged), 'Remise');
        $goods = $order->figures()->total()->subtract($order->billing()->shipping())->amount();

        return $goods === $charged ? null : "settling the charge recorded {$goods} cents of goods for {$charged} charged";
    }

    private function moveSales(Order $order, string $from, string $to, bool $raised): void
    {
        $productId = $this->products[$from]->id();
        $target = $this->item($to);
        $order->lineSet()->fillMissingCosts(new ItemKey($productId, null), Money::cents(120));
        if ($raised) {
            $order->discounts()->raisePrices(new ItemKey($productId, null), $target->sellingPrice, 'Remise');
        }
        $order->discounts()->moveSales(new ItemKey($productId, null), $target);
    }

    private function charges(): ChannelChargePolicy
    {
        return new class($this->channel) implements ChannelChargePolicy {
            public function __construct(private SalesChannel $channel)
            {
            }

            public function chargesOn(Order $order): array
            {
                return $this->channel->rates();
            }
        };
    }

    private function quietly(callable $change): null
    {
        $change();

        return null;
    }

    private function kept(Money $before, Order $order, string $what, callable $change): ?string
    {
        $change();

        return $order->figures()->total()->equals($before) ? null : "{$what} changed the total from {$before->amount()} to {$order->figures()->total()->amount()} cents";
    }

    /**
     * @param array<string, int> $quantities
     */
    private function place(int $number, array $quantities, ?string $covered, int $saved): null
    {
        if (isset($this->orders[$number])) {
            return null;
        }
        $discounts = null === $covered || !isset($quantities[$covered]) ? [] : [$this->automatic(Money::cents(min($saved, $this->products[$covered]->sellingPrice()->multiply($quantities[$covered])->amount())), $covered, $quantities[$covered])];
        $this->orders[$number] = Order::placeOn("CMD-{$number}", $this->channel->id(), $this->workspace, $this->now, new Basket($this->items($quantities), $discounts), $this->channel->rates());

        return null;
    }

    /**
     * @param array<string, int> $quantities
     */
    private function import(int $number, array $quantities, int $unknown, int $charged, int $shipping): ?string
    {
        if (isset($this->orders[$number])) {
            return null;
        }
        $items = [...$this->items($quantities), new OrderedItem(SellableItem::unknown('Divers', Money::cents($unknown)), 1)];
        $this->orders[$number] = Order::imported("CMD-{$number}", $this->workspace, null, $this->channel->id(), $items, new ImportedReceipt('website', "W-{$number}", "W-{$number}", $this->now, Money::cents($charged), Money::cents($shipping), null, null, [], 'Remise', CostLabel::of('Frais')), $this->channel->rates());

        return $this->orders[$number]->figures()->total()->amount() === $charged + $shipping ? null : "imported for {$this->orders[$number]->figures()->total()->amount()} cents, ".($charged + $shipping).' charged';
    }

    private function identify(Order $order, string $name, int $cost): ?string
    {
        $unknown = $this->unknownLine($order);

        return null === $unknown ? null : $this->kept($order->figures()->total(), $order, 'linking a line', fn () => $order->lineSet()->identify($unknown->id(), $this->item($name)->at($unknown->unitPrice()), Money::cents($cost)));
    }

    /**
     * @param array<string, int> $quantities
     */
    private function split(Order $order, array $quantities, bool $byRule): ?string
    {
        $unknown = $this->unknownLine($order);
        if (null === $unknown) {
            return null;
        }
        $before = $order->figures()->total();
        $items = $this->items($quantities);
        $worth = Money::sum(array_map(static fn (OrderedItem $ordered): Money => $ordered->item->sellingPrice->multiply($ordered->quantity), $items));
        $covered = array_key_first($quantities);
        $explained = $worth->subtract($unknown->total())->add(Money::cents(1));
        $byRule = $byRule && !$explained->greaterThan($this->products[$covered]->sellingPrice()->multiply($quantities[$covered]));
        $rule = $byRule ? [$this->automatic($explained, $covered, $quantities[$covered])] : [];
        $order->discounts()->splitLine($unknown->id(), $items, $rule, 'Remise', []);

        return abs($order->figures()->total()->subtract($before)->amount()) <= ($byRule ? self::ROUNDING_TOLERANCE_CENTS : 0) ? null : "splitting a line changed the total from {$before->amount()} to {$order->figures()->total()->amount()} cents";
    }

    private function merge(int $number, int $other): ?string
    {
        $kept = $this->orders[$number];
        $absorbed = $this->orders[$other] ?? null;
        if (null === $absorbed) {
            return null;
        }
        $both = fn (): array => [$kept->figures()->total()->add($absorbed->figures()->total())->amount(), $kept->figures()->costOfGoods()->add($absorbed->figures()->costOfGoods())->amount(), $kept->figures()->suppliesCost()->add($absorbed->figures()->suppliesCost())->amount(), $this->units($kept) + $this->units($absorbed)];
        $before = $both();
        try {
            (new OrderMerge())->absorb($kept, $absorbed, $this->charges());
        } catch (OrdersNotMergeable) {
            return null;
        }
        unset($this->orders[$other]);
        $after = [$kept->figures()->total()->amount(), $kept->figures()->costOfGoods()->amount(), $kept->figures()->suppliesCost()->amount(), $this->units($kept)];

        return $before === $after ? null : 'merging changed [total, cost of goods, supplies, units] from '.json_encode($before).' to '.json_encode($after);
    }

    private function units(Order $order): int
    {
        return array_sum(array_map(static fn (OrderLine $line): int => $line->quantity(), $order->lines()));
    }

    private function markOutsideCatalogue(Order $order): ?string
    {
        $unknown = $this->unknownLine($order);

        return null === $unknown ? null : $this->kept($order->figures()->total(), $order, 'marking a line outside the catalogue', fn () => $order->lineSet()->markOutsideCatalogue($unknown->id()));
    }

    private function unknownLine(Order $order): ?OrderLine
    {
        return array_find($order->lines(), static fn (OrderLine $line): bool => null === $line->productId());
    }

    private function automatic(Money $amount, string $covered, int $units = 1): AppliedDiscount
    {
        return new AppliedDiscount('3 stickers', $amount, $this->automaticRule, null, [new CoveredUnits($this->products[$covered]->id(), null, $units)]);
    }

    private function item(string $name): SellableItem
    {
        return $this->products[$name]->sellable(null);
    }

    /**
     * @param array<string, int> $quantities
     *
     * @return list<OrderedItem>
     */
    private function items(array $quantities): array
    {
        return array_map(fn (string $name, int $quantity): OrderedItem => new OrderedItem($this->item($name), $quantity)->costing(Money::cents(0 === $quantity % 2 ? 0 : 100 * $quantity)), array_keys($quantities), array_values($quantities));
    }
}
