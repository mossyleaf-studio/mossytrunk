<?php

declare(strict_types=1);

namespace App\Stock\Domain;

use App\Identity\Domain\Workspace;
use App\Product\Domain\Product;
use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Domain\Money;
use App\Stock\Domain\Exception\NegativeCount;
use App\Stock\Domain\Exception\NonPositiveStockQuantity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'stock_item')]
#[ORM\UniqueConstraint(name: 'stock_item_product_variant_uniq', columns: ['product_id', 'variant'])]
class StockItem
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\ManyToOne(targetEntity: Product::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Product $product;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $variant;

    #[ORM\Column]
    private int $onHand = 0;

    #[ORM\Column(nullable: true)]
    private ?int $lastUnitCostCents = null;

    #[ORM\Column(type: UlidType::NAME, nullable: true)]
    private ?Ulid $lastCountId = null;

    /** @var Collection<int, StockLot> */
    #[ORM\OneToMany(targetEntity: StockLot::class, mappedBy: 'item', cascade: ['persist'], orphanRemoval: true)]
    private Collection $lots;

    private function __construct(Product $product, ?string $variant)
    {
        $this->id = new Ulid();
        $this->workspace = $product->workspace();
        $this->product = $product;
        $this->variant = $variant;
        $this->lots = new ArrayCollection();
    }

    public static function open(Product $product, ?string $variant): self
    {
        return new self($product, $product->sellable($variant)->variant);
    }

    public function receive(int $quantity, Money $totalCost, LotOrigin $origin, \DateTimeImmutable $receivedAt, ?Ulid $sourceId = null): StockLot
    {
        if ($quantity < 1) {
            throw new NonPositiveStockQuantity();
        }

        $lot = StockLot::received($this, $quantity, max(0, $quantity + min($this->onHand, 0)), $totalCost, $receivedAt, $origin, $sourceId);
        $this->ledger()->add($lot);
        $this->onHand += $quantity;
        if ($lot->isPurchase()) {
            $this->lastUnitCostCents = $lot->unitCost()->amount();
        }

        return $lot;
    }

    public function hasKnownUnitCost(): bool
    {
        return null !== $this->lastUnitCostCents;
    }

    public function withdraw(int $quantity, Money $fallbackUnitCost): Money
    {
        if ($quantity < 1) {
            throw new NonPositiveStockQuantity();
        }

        $consumption = $this->ledger()->draw($quantity);
        $missing = $quantity - $consumption->quantity;
        $this->onHand -= $quantity;

        return $consumption->cost->add($this->costWhenEmpty($fallbackUnitCost)->multiply($missing));
    }

    public function cancelWithdrawal(int $quantity): void
    {
        if ($quantity < 1) {
            throw new NonPositiveStockQuantity();
        }

        $this->onHand += $quantity;
        $this->ledger()->rebalance($this->onHand);
    }

    public function takeBack(int $quantity, Money $totalCost, \DateTimeImmutable $returnedAt, Ulid $orderId): void
    {
        $this->receive($quantity, $totalCost, LotOrigin::Return, $returnedAt, $orderId);
    }

    /**
     * @return list<ReturnedUnits>
     */
    public function cancelReturnOf(Ulid $orderId): array
    {
        $erased = $this->ledger()->removeReturnsOf($orderId, $this->countedAfter(...));
        $this->onHand -= $erased;
        $this->ledger()->rebalance($this->onHand);

        return $this->ledger()->returnsOf($orderId);
    }

    public function countedAfter(Ulid $id): bool
    {
        return new LastCount($this->lastCountId)->isAfter($id);
    }

    public function correctTo(int $counted, Money $fallbackUnitCost, \DateTimeImmutable $countedAt): StockCorrection
    {
        if ($counted < 0) {
            throw new NegativeCount();
        }

        $this->lastCountId = new Ulid();
        $expected = $this->onHand;
        if ($counted < $expected) {
            return new StockCorrection($expected, $counted, $this->withdraw($expected - $counted, $fallbackUnitCost));
        }
        if ($counted > $expected) {
            $found = $counted - $expected;
            $this->receive($found, ($this->ledger()->nextUnitCost() ?? $this->costWhenEmpty($fallbackUnitCost))->multiply($found), LotOrigin::Correction, $countedAt);
        }

        return new StockCorrection($expected, $counted, Money::zero());
    }

    public function absorb(self $other): void
    {
        $moment = new Ulid();
        $mine = new LastCount($this->lastCountId);
        $theirs = new LastCount($other->lastCountId);
        $this->ledger()->countedFrom($moment, $theirs, $mine);
        $other->ledger()->countedFrom($moment, $mine, $theirs);
        new AbsorbedLots($this->ledger(), $this)->add($other->lots());
        $this->onHand += $other->onHand;
        $this->lastCountId = new LastCount($this->lastCountId)->orLater($other->lastCountId);
        $this->ledger()->rebalance($this->onHand);
        $this->lastUnitCostCents = $this->ledger()->latestPurchase()?->unitCost()->amount() ?? $this->lastUnitCostCents ?? $other->lastUnitCostCents;
    }

    public function restate(Ulid $supplierOrderId, int $quantity, Money $totalCost, \DateTimeImmutable $receivedAt): ?StockLot
    {
        $previous = $this->lotFrom($supplierOrderId);
        if (null === $previous) {
            return $quantity > 0 ? $this->receive($quantity, $totalCost, LotOrigin::SupplierOrder, $receivedAt, $supplierOrderId) : null;
        }
        if ($quantity < 0) {
            throw new NonPositiveStockQuantity();
        }
        if ($totalCost->isNegative()) {
            throw new NegativeAmount('paid_price');
        }

        $this->onHand += $quantity - $previous->quantity();
        $lot = $this->ledger()->restate($this, $previous, $quantity, $totalCost, $receivedAt);
        $this->ledger()->rebalance($this->onHand);
        $this->lastUnitCostCents = $this->ledger()->latestPurchase()?->unitCost()->amount() ?? $this->lastUnitCostCents;

        return $lot;
    }

    public function moveLotsOf(Ulid $fromSupplierOrderId, Ulid $toSupplierOrderId): void
    {
        $this->ledger()->move($this, $fromSupplierOrderId, $toSupplierOrderId);
    }

    public function firstPurchaseUnitCost(): ?Money
    {
        return $this->ledger()->firstPurchaseUnitCost();
    }

    public function isLatestPurchase(StockLot $lot): bool
    {
        return $this->ledger()->latestPurchase() === $lot;
    }

    public function lotFrom(Ulid $supplierOrderId): ?StockLot
    {
        return $this->ledger()->lotFrom($supplierOrderId);
    }

    public function remainingValue(): Money
    {
        return $this->ledger()->remainingValue();
    }

    public function isLowAt(int $threshold): bool
    {
        return $this->onHand <= $threshold;
    }

    public function isNegative(): bool
    {
        return $this->onHand < 0;
    }

    /**
     * @return list<StockLot>
     */
    public function lots(): array
    {
        return $this->ledger()->sorted();
    }

    private function ledger(): StockLots
    {
        return new StockLots($this->lots);
    }

    private function costWhenEmpty(Money $fallbackUnitCost): Money
    {
        return null === $this->lastUnitCostCents ? $fallbackUnitCost : Money::cents($this->lastUnitCostCents);
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function product(): Product
    {
        return $this->product;
    }

    public function variant(): ?string
    {
        return $this->variant;
    }

    public function onHand(): int
    {
        return $this->onHand;
    }

    public function workspace(): Workspace
    {
        return $this->workspace;
    }
}
