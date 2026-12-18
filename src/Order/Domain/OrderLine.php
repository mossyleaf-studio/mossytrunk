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

    #[ORM\Column(type: 'takings')]
    private Takings $takings;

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

    #[ORM\Column]
    private bool $outsideCatalogue;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'discount_')]
    private Money $discount;

    public function __construct(Order $order, SellableItem $item, int $quantity, ?Money $cost)
    {
        if ($quantity < 1) {
            throw new InvalidOrderQuantity();
        }

        $this->id = new Ulid();
        $this->takings = Takings::at(new Ulid(), $quantity, $item->key());
        $this->order = $order;
        $this->productId = $item->productId;
        $this->variant = $item->variant;
        $this->productName = $item->productName;
        $this->unitPrice = $item->sellingPrice;
        $this->costCents = $cost?->amount();
        $this->quantity = $this->takings->quantity();
        $this->outsideCatalogue = $item->outsideCatalogue;
        $this->discount = Money::zero();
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
        return new SellableItem($this->productId, $this->variant, $this->productName, $this->unitPrice, Money::zero(), null, $this->outsideCatalogue);
    }

    public function reassign(SellableItem $item): void
    {
        $this->productId = $item->productId;
        $this->variant = $item->variant;
        $this->productName = $item->productName;
        $this->outsideCatalogue = $item->outsideCatalogue;
    }

    public function copyInto(Order $order): self
    {
        $copy = clone $this;
        $copy->id = new Ulid();
        $copy->takings = $this->takings;
        $copy->order = $order;

        return $copy;
    }

    public function identify(SellableItem $item, ?Money $cost): void
    {
        $this->requireNoProduct();
        if (!$item->isKnown()) {
            throw new UnknownProductChosen();
        }

        $this->reassign($item);
        $this->takings = Takings::at(new Ulid(), $this->takings->quantity(), $item->key());
        $this->costCents = $cost?->amount();
    }

    public function markOutsideCatalogue(): void
    {
        $this->requireNoProduct();
        $this->outsideCatalogue = true;
        $this->costCents = 0;
    }

    private function requireNoProduct(): void
    {
        if ($this->hasProduct()) {
            throw new LineAlreadyIdentified($this->label());
        }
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
        $this->costCents = $recosted?->amount() ?? $this->costCents;

        return null !== $recosted;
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

    public function add(Takings $taken, ?Money $cost): void
    {
        if ($taken->quantity() < 1) {
            throw new InvalidOrderQuantity();
        }

        $this->takings = $this->takings->plus($taken);
        $this->quantity = $this->takings->quantity();
        $this->costCents = null === $cost ? null : $this->knownCost()?->add($cost)->amount();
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

    /**
     * @param callable(Ulid): bool $uncounted
     */
    public function countedFrom(callable $uncounted, Ulid $moment): void
    {
        $this->takings = $this->takings->countedFrom($uncounted, $moment);
        $this->quantity = $this->takings->quantity();
    }

    public function takings(): Takings
    {
        return $this->takings;
    }

    public function productId(): ?Ulid
    {
        return $this->productId;
    }

    public function hasProduct(): bool
    {
        return null !== $this->productId;
    }

    public function sellsUnknownProduct(): bool
    {
        return null === $this->productId && !$this->outsideCatalogue;
    }

    public function isOutsideCatalogue(): bool
    {
        return $this->outsideCatalogue;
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

    public function unitCost(): Money
    {
        return $this->cost()->prorate(1, $this->quantity);
    }

    public function quantity(): int
    {
        return $this->quantity;
    }
}
