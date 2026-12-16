<?php

declare(strict_types=1);

namespace App\Purchasing\Domain;

use App\Purchasing\Domain\Exception\SupplierOrdersNotMergeable;
use App\Shared\Domain\Money;

final readonly class SupplierOrderMerge
{
    public function __construct(private SupplierOrder $into, private SupplierOrder $other)
    {
    }

    public function assertPossible(): void
    {
        $obstacle = $this->mergeObstacleWith();
        if (null !== $obstacle) {
            throw new SupplierOrdersNotMergeable($obstacle);
        }
    }

    public function orderedOn(): \DateTimeImmutable
    {
        return min($this->into->orderedOn(), $this->other->orderedOn());
    }

    public function receivedAt(): ?\DateTimeImmutable
    {
        $mine = $this->into->receivedAt();
        $theirs = $this->other->receivedAt();

        return null === $mine || null === $theirs ? $mine : min($mine, $theirs);
    }

    public function joinSupplierReference(): ?string
    {
        $mine = $this->into->supplierReference();
        $theirs = $this->other->supplierReference();
        if (null === $theirs || $theirs === $mine) {
            return $mine;
        }

        return null === $mine ? $theirs : $mine.', '.$theirs;
    }

    public function discount(): Money
    {
        return $this->into->discount()->add($this->other->discount());
    }

    public function deliveryFees(): Money
    {
        return $this->into->deliveryFees()->add($this->other->deliveryFees());
    }

    private function mergeObstacleWith(): ?string
    {
        return match (true) {
            $this->other === $this->into || $this->other->id()->equals($this->into->id()) => 'same_order',
            !$this->other->supplier()->id()->equals($this->into->supplier()->id()) => 'different_supplier',
            $this->other->status() !== $this->into->status() => 'different_status',
            !$this->other->exchangeRate()->equals($this->into->exchangeRate()) => 'different_currency',
            mb_strlen($this->joinSupplierReference() ?? '') > SupplierOrder::SUPPLIER_REFERENCE_MAX_LENGTH => 'supplier_reference_too_long',
            default => null,
        };
    }
}
