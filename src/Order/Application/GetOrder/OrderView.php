<?php

declare(strict_types=1);

namespace App\Order\Application\GetOrder;

use App\Order\Domain\ImportedSale;
use App\Order\Domain\Order;
use App\Order\Domain\OrderLine;
use App\Order\Domain\OrderSupply;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\OrderCharge;

final readonly class OrderView
{
    /**
     * @param list<array{id: string, productId: ?string, label: string, quantity: int, unitPrice: int, total: int, unitCost: int, cost: int, outsideCatalogue: bool}> $lines
     * @param array{id: string, name: string}|null                                                                                                                    $event
     * @param list<array{reference: string}>                                                                                                                          $importedSales
     * @param list<array{label: string, amount: int, ruleId: ?string, manual?: array{kind: string, value: int}}>                                                      $discounts
     * @param list<array{id: string, productId: string, label: string, quantity: int, cost: int}>                                                                     $supplies
     * @param list<array{label: string, amount: int}>                                                                                                                 $charges
     * @param array{url: ?string}|null                                                                                                                                $refundAtSource
     */
    public function __construct(
        public string $id,
        public string $reference,
        public string $placedAt,
        public ?array $event,
        public string $source,
        public string $sourceLabel,
        public ?string $paymentMethod,
        public array $lines,
        public array $discounts,
        public int $subtotal,
        public int $discountTotal,
        public int $shipping,
        public int $total,
        public int $costOfGoods,
        public int $margin,
        public array $importedSales,
        public ?string $refundedAt,
        public ?string $channelName,
        public ?string $channelId,
        public array $supplies,
        public int $suppliesCost,
        public array $charges,
        public int $postage,
        public int $channelCosts,
        public ?string $note,
        public bool $cancelled,
        public ?array $refundAtSource,
    ) {
    }

    /**
     * @param array{url: ?string}|null $refundAtSource
     */
    public static function fromOrder(Order $order, string $sourceLabel, ?string $channelName = null, ?string $eventName = null, ?array $refundAtSource = null): self
    {
        return new self(
            (string) $order->id(),
            $order->reference(),
            BusinessTime::atom($order->placedAt()),
            null === $order->eventId() ? null : ['id' => (string) $order->eventId(), 'name' => $eventName ?? ''],
            $order->source(),
            $sourceLabel,
            $order->paymentMethod()?->value,
            array_map(static fn (OrderLine $line): array => [
                'id' => (string) $line->id(),
                'productId' => null === $line->productId() ? null : (string) $line->productId(),
                'label' => $line->label(),
                'quantity' => $line->quantity(),
                'unitPrice' => $line->unitPrice()->amount(),
                'total' => $line->total()->amount(),
                'unitCost' => $line->unitCost()->amount(),
                'cost' => $line->cost()->amount(),
                'outsideCatalogue' => $line->isOutsideCatalogue(),
            ], $order->lines()),
            array_map(static fn (AppliedDiscount $discount): array => $discount->toArray(), $order->appliedDiscounts()),
            $order->figures()->subtotal()->amount(),
            $order->figures()->discountTotal()->amount(),
            $order->billing()->shipping()->amount(),
            $order->figures()->total()->amount(),
            $order->figures()->costOfGoods()->amount(),
            $order->figures()->profit()->amount(),
            array_map(static fn (ImportedSale $sale): array => ['reference' => $sale->reference()], $order->importedSet()->items()),
            null === $order->lifecycle()->refundedAt() ? null : BusinessTime::atom($order->lifecycle()->refundedAt()),
            $channelName,
            null === $order->channelId() ? null : (string) $order->channelId(),
            array_map(static fn (OrderSupply $supply): array => [
                'id' => (string) $supply->id(),
                'productId' => (string) $supply->productId(),
                'label' => $supply->label(),
                'quantity' => $supply->quantity(),
                'cost' => $supply->cost()->amount(),
            ], $order->supplySet()->items()),
            $order->figures()->suppliesCost()->amount(),
            array_map(static fn (OrderCharge $charge): array => $charge->toArray(), $order->figures()->channelCharges()),
            $order->billing()->postage()->amount(),
            $order->figures()->channelCosts()->amount(),
            $order->note(),
            $order->lifecycle()->isCancelled(),
            $refundAtSource,
        );
    }
}
