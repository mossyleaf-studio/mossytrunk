<?php

declare(strict_types=1);

namespace App\Purchasing\Domain;

use App\Purchasing\Domain\Exception\NegativeReceivedQuantity;
use App\Purchasing\Domain\Exception\NonPositiveOrderedQuantity;
use App\Purchasing\Domain\Exception\PriceGroupTooLong;
use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Shared\Domain\OptionalText;
use App\Shared\Domain\SellableItem;
use App\Shared\Domain\VariantLabel;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'supplier_order_line')]
class SupplierOrderLine
{
    public const PRICE_GROUP_MAX_LENGTH = 100;

    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: SupplierOrder::class, inversedBy: 'lines')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private SupplierOrder $order;

    #[ORM\Embedded(class: ItemKey::class, columnPrefix: false)]
    private ItemKey $itemKey;

    #[ORM\Column(length: 255)]
    private string $productName;

    #[ORM\Column]
    private int $orderedQuantity;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'total_price_')]
    private Money $totalPrice;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'discount_share_')]
    private Money $discountShare;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'fees_share_')]
    private Money $feesShare;

    #[ORM\Column(nullable: true)]
    private ?int $receivedQuantity = null;

    #[ORM\Column(length: self::PRICE_GROUP_MAX_LENGTH, nullable: true)]
    private ?string $priceGroup;

    #[ORM\Column]
    private int $position;

    public function __construct(SupplierOrder $order, PurchasedItem $purchased, int $position)
    {
        if ($purchased->quantity < 1) {
            throw new NonPositiveOrderedQuantity();
        }
        if ($purchased->totalPrice->isNegative()) {
            throw new NegativeAmount('paid_price');
        }
        $priceGroup = OptionalText::of($purchased->group);
        if (null !== $priceGroup && mb_strlen($priceGroup) > self::PRICE_GROUP_MAX_LENGTH) {
            throw new PriceGroupTooLong(self::PRICE_GROUP_MAX_LENGTH);
        }

        $this->id = new Ulid();
        $this->order = $order;
        $this->itemKey = new ItemKey($purchased->productId, $purchased->item->variant);
        $this->productName = $purchased->item->productName;
        $this->orderedQuantity = $purchased->quantity;
        $this->totalPrice = $purchased->totalPrice;
        $this->discountShare = Money::zero();
        $this->feesShare = Money::zero();
        $this->priceGroup = $priceGroup;
        $this->position = $position;
    }

    public function share(Money $discount, Money $fees): void
    {
        $this->discountShare = $discount;
        $this->feesShare = $fees;
    }

    public function landedCost(): Money
    {
        return $this->totalPrice->subtract($this->discountShare)->add($this->feesShare);
    }

    public function receive(int $quantity): void
    {
        if ($quantity < 0) {
            throw new NegativeReceivedQuantity($this->label());
        }

        $this->receivedQuantity = $quantity;
    }

    public function absorb(self $other): void
    {
        $this->orderedQuantity += $other->orderedQuantity;
        $this->totalPrice = $this->totalPrice->add($other->totalPrice);
        $this->receivedQuantity = null === $this->receivedQuantity && null === $other->receivedQuantity ? null : (int) $this->receivedQuantity + (int) $other->receivedQuantity;
    }

    public function moveTo(ItemKey $to, SellableItem $item): void
    {
        $this->itemKey = $to;
        $this->productName = $item->productName;
    }

    public function copyInto(SupplierOrder $order, int $position): self
    {
        $copy = clone $this;
        $copy->id = new Ulid();
        $copy->order = $order;
        $copy->position = $position;

        return $copy;
    }

    public function isFor(ItemKey $key): bool
    {
        return $this->itemKey->equals($key);
    }

    public function plannedUnitCost(): Money
    {
        return $this->landedCost()->prorate(1, $this->orderedQuantity);
    }

    public function unitCost(): ?Money
    {
        return null === $this->receivedQuantity || 0 === $this->receivedQuantity ? null : $this->landedCost()->prorate(1, $this->receivedQuantity);
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function productId(): Ulid
    {
        return $this->itemKey->productId;
    }

    public function variant(): ?string
    {
        return $this->itemKey->variant;
    }

    public function key(): ItemKey
    {
        return $this->itemKey;
    }

    public function label(): string
    {
        return VariantLabel::display($this->productName, $this->itemKey->variant);
    }

    public function orderedQuantity(): int
    {
        return $this->orderedQuantity;
    }

    public function totalPrice(): Money
    {
        return $this->totalPrice;
    }

    public function discountShare(): Money
    {
        return $this->discountShare;
    }

    public function feesShare(): Money
    {
        return $this->feesShare;
    }

    public function receivedQuantity(): ?int
    {
        return $this->receivedQuantity;
    }

    public function priceGroup(): ?string
    {
        return $this->priceGroup;
    }

    public function position(): int
    {
        return $this->position;
    }
}
