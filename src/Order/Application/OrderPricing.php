<?php

declare(strict_types=1);

namespace App\Order\Application;

use App\Design\Domain\DesignCollectionRepository;
use App\Design\Domain\FormatRepository;
use App\Discount\Domain\BasketLine;
use App\Discount\Domain\DiscountCalculator;
use App\Discount\Domain\DiscountRule;
use App\Discount\Domain\DiscountRuleRepository;
use App\Order\Domain\Exception\InvalidOrderQuantity;
use App\Order\Domain\OrderedItem;
use App\Product\Domain\ProductRepository;
use App\Sales\Domain\SalesChannel;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\Money;
use Symfony\Component\Uid\Ulid;

final readonly class OrderPricing
{
    public function __construct(
        private ProductRepository $products,
        private DiscountRuleRepository $discountRules,
        private DiscountCalculator $calculator,
        private DesignCollectionRepository $collections,
        private FormatRepository $formats,
    ) {
    }

    /**
     * @param list<RequestedLine> $lines
     *
     * @return list<OrderedItem>
     */
    public function items(array $lines, \DateTimeImmutable $placedAt, ?SalesChannel $channel = null): array
    {
        return array_map(function (RequestedLine $line) use ($placedAt, $channel): OrderedItem {
            if ($line->quantity < 1) {
                throw new InvalidOrderQuantity();
            }

            $product = $this->products->get(Ulid::fromString($line->productId));

            return new OrderedItem($product->prices()->sellableOn($channel?->id(), $line->variant, $placedAt), $line->quantity);
        }, $lines);
    }

    /**
     * @return list<DiscountRule>
     */
    public function rules(): array
    {
        return $this->discountRules->all();
    }

    /**
     * @param list<OrderedItem>       $items
     * @param list<DiscountRule>|null $rules
     * @param list<string>            $grantedRuleIds
     *
     * @return list<AppliedDiscount>
     */
    public function discounts(array $items, \DateTimeImmutable $placedAt, ?array $rules = null, array $grantedRuleIds = []): array
    {
        $rules ??= $this->rules();
        $collections = array_any($rules, static fn (DiscountRule $rule): bool => $rule->filtersByCollection()) ? $this->collections->byProduct() : [];
        $formats = array_any($rules, static fn (DiscountRule $rule): bool => $rule->filtersByFormat()) ? $this->formats->idsByProduct() : [];
        $basket = array_values(array_filter(array_map(
            static fn (OrderedItem $ordered): ?BasketLine => BasketLine::of($ordered->item, $ordered->quantity, ($collections[(string) $ordered->item->productId] ?? null)?->id(), $formats[(string) $ordered->item->productId] ?? null),
            $items,
        )));

        $granted = array_map(fn (string $ruleId): AppliedDiscount => $this->discountRules->get(Ulid::fromString($ruleId))->grantOn($placedAt), array_values(array_unique($grantedRuleIds)));
        $subtotal = Money::sum(array_map(static fn (OrderedItem $ordered): Money => $ordered->item->sellingPrice->multiply($ordered->quantity), $items));

        return AppliedDiscount::settle([...$this->calculator->calculate($basket, $rules, $placedAt), ...$granted], $subtotal);
    }
}
