<?php

declare(strict_types=1);

namespace App\Order\Application\CoverRuleDiscounts;

use App\Discount\Domain\DiscountRule;
use App\Order\Application\OrderPricing;
use App\Order\Domain\Order;
use App\Order\Domain\OrderedItem;
use App\Order\Domain\OrderLine;
use App\Order\Domain\OrderRepository;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\Money;
use App\Shared\Domain\SellableItem;

final readonly class CoverRuleDiscountsHandler
{
    public function __construct(
        private OrderRepository $orders,
        private ProductRepository $products,
        private OrderPricing $pricing,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(): int
    {
        $rules = $this->pricing->rules();
        $covered = 0;
        foreach ($this->orders->withRuleDiscounts() as $order) {
            if (array_any($order->appliedDiscounts(), static fn (AppliedDiscount $discount): bool => $discount->awaitsItsCovers())
                && $order->coverDiscounts($this->pricing->discounts($this->itemsOf($order), $order->placedAt(), self::rulesAppliedTo($order, $rules)))) {
                ++$covered;
            }
        }
        $this->transaction->commit();

        return $covered;
    }

    /**
     * @return list<OrderedItem>
     */
    private function itemsOf(Order $order): array
    {
        $products = $this->products->findByIds(array_values(array_filter(array_map(static fn (OrderLine $line) => $line->productId(), $order->lines()))));
        $items = [];
        foreach ($order->lines() as $line) {
            $product = $products[(string) $line->productId()] ?? null;
            if (null !== $product) {
                $items[] = new OrderedItem(new SellableItem($product->id(), $line->variant(), $line->productName(), $line->unitPrice(), Money::zero(), $product->type()->id()), $line->quantity());
            }
        }

        return $items;
    }

    /**
     * @param list<DiscountRule> $rules
     *
     * @return list<DiscountRule>
     */
    private static function rulesAppliedTo(Order $order, array $rules): array
    {
        $applied = array_map(static fn (AppliedDiscount $discount): string => (string) $discount->ruleId, $order->appliedDiscounts());

        return array_values(array_filter($rules, static fn (DiscountRule $rule): bool => \in_array((string) $rule->id(), $applied, true)));
    }
}
