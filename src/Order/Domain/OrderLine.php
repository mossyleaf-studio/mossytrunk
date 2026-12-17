<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Order\Domain\Exception\InvalidOrderQuantity;
use App\Order\Domain\Exception\LineAlreadyIdentified;
use App\Order\Domain\Exception\UnknownProductChosen;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Shared\Domain\SellableItem;
use App\Shared\Domain\VariantLabel;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'order_line')]
#[ORM\Index(name: 'order_line_product_idx', columns: ['product_id'])]
class OrderLine
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Order::class, inversedBy: 'lines')]
    #[ORM\JoinColumn(name: 'order_id', nullable: false, onDelete: 'CASCADE')]
    private Order $order;

    #[ORM\Column(type: UlidType::NAME, nullable: true)]
    private ?Ulid $productId;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $variant;

    #[ORM\Column(length: 255)]
    private string $productName;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'unit_price_')]
    private Money $unitPrice;

    #[ORM\Column(name: 'cost_cents', type: 'integer', nullable: true)]
    private ?int $costCents;

    #[ORM\Column]
    private int $quantity;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'discount_')]
    private Money $discount;

    #[ORM\Column(options: ['default' => 0])]
    private int $explained;

    #[ORM\Column(type: UlidType::NAME)]
    private Ulid $withdrawnAt;

    public function __construct(Order $order, SellableItem $item, int $quantity, ?Money $cost, int $explained = 0)
    {
        if ($quantity < 1) {
            throw new InvalidOrderQuantity();
        }

        $this->id = new Ulid();
        $this->order = $order;
        $this->productId = $item->productId;
        $this->variant = $item->variant;
        $this->productName = $item->productName;
        $this->unitPrice = $item->sellingPrice;
        $this->costCents = $cost?->amount();
        $this->quantity = $quantity;
        $this->discount = Money::zero();
        $this->explained = $explained;
        $this->withdrawnAt = $this->id;
    }

    public function isFor(ItemKey $key): bool
    {
        return null !== $this->productId && new ItemKey($this->productId, $this->variant)->equals($key);
    }

    public function sellsAt(SellableItem $item): bool
    {
        return null !== $item->productId && $this->isFor(new ItemKey($item->productId, $item->variant)) && $this->unitPrice->equals($item->sellingPrice);
    }

    public function sellable(): SellableItem
    {
        return new SellableItem($this->productId, $this->variant, $this->productName, $this->unitPrice, Money::zero(), null);
    }

    public function reassign(SellableItem $item): void
    {
        $this->productId = $item->productId;
        $this->variant = $item->variant;
        $this->productName = $item->productName;
    }

    public function copyInto(Order $order): self
    {
        $copy = clone $this;
        $copy->id = new Ulid();
        $copy->order = $order;

        return $copy;
    }

    public function identify(SellableItem $item, ?Money $cost, int $explained = 0): void
    {
        if (!$this->sellsUnknownProduct()) {
            throw new LineAlreadyIdentified($this->label());
        }
        if (!$item->isKnown()) {
            throw new UnknownProductChosen();
        }

        $this->reassign($item);
        $this->costCents = $cost?->amount();
        $this->explained = $explained;
        $this->withdrawnAt = new Ulid();
    }

    public function hasUnknownCost(): bool
    {
        return null !== $this->productId && null === $this->costCents;
    }

    public function costAt(Money $unitCost): void
    {
        $this->costCents = $unitCost->multiply($this->quantity)->amount();
    }

    /**
     * @param callable(int, Money): ?Money $newCost
     */
    public function recost(callable $newCost): bool
    {
        $recosted = $newCost($this->quantity, $this->cost());
        if (null === $recosted) {
            return false;
        }
        $this->costCents = $recosted->amount();

        return true;
    }

    public function raiseTo(Money $unitPrice): Money
    {
        if (!$unitPrice->greaterThan($this->unitPrice)) {
            return Money::zero();
        }
        $raise = $unitPrice->subtract($this->unitPrice)->multiply($this->quantity);
        $this->unitPrice = $unitPrice;

        return $raise;
    }

    public function add(int $quantity, ?Money $cost, int $explained, Ulid $withdrawnAt): void
    {
        if ($quantity < 1) {
            throw new InvalidOrderQuantity();
        }

        $this->quantity += $quantity;
        $this->explained += $explained;
        $this->withdrawnAt = max($withdrawnAt, $this->withdrawnAt);
        $costs = [$this->costCents, $cost?->amount()];
        $this->costCents = [null, null] === $costs ? null : array_sum($costs);
    }

    public function total(): Money
    {
        return $this->unitPrice->multiply($this->quantity);
    }

    public function knownCost(): ?Money
    {
        return null === $this->costCents ? null : Money::cents($this->costCents);
    }

    public function cost(): Money
    {
        return Money::cents($this->costCents ?? 0);
    }

    public function shareDiscount(Money $discount): void
    {
        $this->discount = $discount;
    }

    public function discount(): Money
    {
        return $this->discount;
    }

    public function revenue(): Money
    {
        return $this->total()->subtract($this->discount);
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function productId(): ?Ulid
    {
        return $this->productId;
    }

    public function sellsUnknownProduct(): bool
    {
        return null === $this->productId;
    }

    public function variant(): ?string
    {
        return $this->variant;
    }

    public function productName(): string
    {
        return $this->productName;
    }

    public function label(): string
    {
        return VariantLabel::display($this->productName, $this->variant);
    }

    public function unitPrice(): Money
    {
        return $this->unitPrice;
    }

    public function quantity(): int
    {
        return $this->quantity;
    }

    public function withdrawnAt(): Ulid
    {
        return $this->withdrawnAt;
    }

    public function explained(): int
    {
        return $this->explained;
    }
}
