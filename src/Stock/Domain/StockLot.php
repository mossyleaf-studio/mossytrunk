<?php

declare(strict_types=1);

namespace App\Stock\Domain;

use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Domain\Money;
use App\Stock\Domain\Exception\InconsistentLotRemaining;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'stock_lot')]
class StockLot
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\Column(type: UlidType::NAME)]
    private Ulid $receivedWith;

    #[ORM\ManyToOne(targetEntity: StockItem::class, inversedBy: 'lots')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private StockItem $item;

    #[ORM\Column]
    private int $quantity;

    #[ORM\Column]
    private int $remaining;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'total_cost_')]
    private Money $totalCost;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $receivedAt;

    #[ORM\Column(length: 16, enumType: LotOrigin::class)]
    private LotOrigin $origin;

    #[ORM\Column(type: UlidType::NAME, nullable: true)]
    private ?Ulid $sourceId;

    private function __construct(StockItem $item, int $quantity, int $remaining, Money $totalCost, \DateTimeImmutable $receivedAt, LotOrigin $origin, ?Ulid $sourceId)
    {
        if ($remaining < 0 || $remaining > $quantity) {
            throw new InconsistentLotRemaining();
        }
        if ($totalCost->isNegative()) {
            throw new NegativeAmount('paid_price');
        }
        $this->id = $this->receivedWith = new Ulid();
        $this->item = $item;
        $this->quantity = $quantity;
        $this->remaining = $remaining;
        $this->totalCost = $totalCost;
        $this->receivedAt = $receivedAt;
        $this->origin = $origin;
        $this->sourceId = $sourceId;
    }

    public static function received(StockItem $item, int $quantity, int $remaining, Money $totalCost, \DateTimeImmutable $receivedAt, LotOrigin $origin, ?Ulid $sourceId): self
    {
        return new self($item, $quantity, $remaining, $totalCost, $receivedAt, $origin, $sourceId);
    }

    public static function restated(StockItem $item, self $previous, int $quantity, Money $totalCost, \DateTimeImmutable $receivedAt): self
    {
        $remaining = max(0, min($quantity, $previous->remaining + $quantity - $previous->quantity));

        return new self($item, $quantity, $remaining, $totalCost, $receivedAt, LotOrigin::SupplierOrder, $previous->sourceId);
    }

    public static function mergedFrom(StockItem $item, self $moved, ?self $kept, Ulid $supplierOrderId): self
    {
        return new self(
            $item,
            $moved->quantity + ($kept?->quantity() ?? 0),
            $moved->remaining + ($kept?->remaining() ?? 0),
            $moved->totalCost->add($kept?->totalCost() ?? Money::zero()),
            null === $kept ? $moved->receivedAt : min($moved->receivedAt, $kept->receivedAt),
            LotOrigin::SupplierOrder,
            $supplierOrderId,
        );
    }

    public function copyFor(StockItem $item): self
    {
        $copy = new self($item, $this->quantity, $this->remaining, $this->totalCost, $this->receivedAt, $this->origin, $this->sourceId);
        $copy->receivedWith = $this->receivedWith;

        return $copy;
    }

    public function consume(int $wanted): LotConsumption
    {
        $taken = min($wanted, $this->remaining);
        $consumedBefore = $this->quantity - $this->remaining;
        $this->remaining -= $taken;

        return new LotConsumption($taken, $this->costOfFirst($consumedBefore + $taken)->subtract($this->costOfFirst($consumedBefore)));
    }

    public function refill(int $wanted): int
    {
        $given = min($wanted, $this->quantity - $this->remaining);
        $this->remaining += $given;

        return $given;
    }

    public function revisedAs(?self $revised): ?LotRevision
    {
        if (null === $revised) {
            return null;
        }
        $revision = new LotRevision($this->totalCost, $this->quantity, $revised->totalCost, $revised->quantity);

        return $revision->changesUnitCost() ? $revision : null;
    }

    public function isExhausted(): bool
    {
        return 0 === $this->remaining;
    }

    public function remainingValue(): Money
    {
        return $this->totalCost->subtract($this->costOfFirst($this->quantity - $this->remaining));
    }

    public function unitCost(): Money
    {
        return $this->costOfFirst(1);
    }

    public function comesBefore(self $other): bool
    {
        return $this->receivedAt == $other->receivedAt
            ? (string) $this->id < (string) $other->id
            : $this->receivedAt < $other->receivedAt;
    }

    private function costOfFirst(int $units): Money
    {
        return $this->totalCost->prorate($units, $this->quantity);
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function receivedWith(): Ulid
    {
        return $this->receivedWith;
    }

    public function quantity(): int
    {
        return $this->quantity;
    }

    public function remaining(): int
    {
        return $this->remaining;
    }

    public function totalCost(): Money
    {
        return $this->totalCost;
    }

    public function receivedAt(): \DateTimeImmutable
    {
        return $this->receivedAt;
    }

    public function isFrom(Ulid $supplierOrderId): bool
    {
        return LotOrigin::SupplierOrder === $this->origin && null !== $this->sourceId && $this->sourceId->equals($supplierOrderId);
    }

    public function isPurchase(): bool
    {
        return LotOrigin::Purchase === $this->origin || LotOrigin::SupplierOrder === $this->origin;
    }

    public function countedFrom(Ulid $moment): void
    {
        $this->receivedWith = $moment;
    }

    public function isReturnOf(Ulid $orderId): bool
    {
        return LotOrigin::Return === $this->origin && null !== $this->sourceId && $this->sourceId->equals($orderId);
    }

    public function origin(): LotOrigin
    {
        return $this->origin;
    }

    public function sourceId(): ?Ulid
    {
        return $this->sourceId;
    }
}
