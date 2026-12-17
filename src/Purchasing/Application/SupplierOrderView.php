<?php

declare(strict_types=1);

namespace App\Purchasing\Application;

use App\Purchasing\Domain\SupplierOrder;
use App\Purchasing\Domain\SupplierOrderLine;
use App\Shared\Domain\BusinessTime;

final readonly class SupplierOrderView
{
    /**
     * @param array{id: string, name: string}                                                                                                                                                                                                                       $supplier
     * @param list<array{id: string, productId: string, variant: ?string, label: string, orderedQuantity: int, receivedQuantity: ?int, totalPrice: int, discountShare: int, feesShare: int, landedCost: int, plannedUnitCost: int, unitCost: ?int, group: ?string}> $lines
     */
    public function __construct(
        public string $id,
        public string $reference,
        public ?string $supplierReference,
        public array $supplier,
        public string $orderedOn,
        public string $status,
        public ?string $receivedAt,
        public ?string $receivedOn,
        public int $subtotal,
        public int $discount,
        public int $deliveryFees,
        public int $total,
        public string $currency,
        public float $exchangeRate,
        public int $totalInEuros,
        public int $orderedUnits,
        public ?int $receivedUnits,
        public array $lines,
    ) {
    }

    public static function of(SupplierOrder $order): self
    {
        return new self(
            (string) $order->id(),
            $order->reference(),
            $order->supplierReference(),
            ['id' => (string) $order->supplier()->id(), 'name' => $order->supplier()->name()],
            $order->orderedOn()->format('Y-m-d'),
            $order->status()->value,
            $order->receivedAt()?->format(\DateTimeInterface::ATOM),
            null === $order->receivedAt() ? null : BusinessTime::day($order->receivedAt()),
            $order->subtotal()->amount(),
            $order->discount()->amount(),
            $order->deliveryFees()->amount(),
            $order->total()->amount(),
            $order->exchangeRate()->currency()->value,
            $order->exchangeRate()->rate(),
            $order->inEuros($order->total())->amount(),
            $order->orderedUnits(),
            $order->isReceived() ? $order->receivedUnits() : null,
            array_map(static fn (SupplierOrderLine $line): array => [
                'id' => (string) $line->id(),
                'productId' => (string) $line->productId(),
                'variant' => $line->variant(),
                'label' => $line->label(),
                'orderedQuantity' => $line->orderedQuantity(),
                'receivedQuantity' => $line->receivedQuantity(),
                'group' => $line->priceGroup(),
                'totalPrice' => $line->totalPrice()->amount(),
                'discountShare' => $line->discountShare()->amount(),
                'feesShare' => $line->feesShare()->amount(),
                'landedCost' => $line->landedCost()->amount(),
                'plannedUnitCost' => $order->inEuros($line->plannedUnitCost())->amount(),
                'unitCost' => null === $line->unitCost() ? null : $order->inEuros($line->unitCost())->amount(),
            ], $order->lines()),
        );
    }
}
