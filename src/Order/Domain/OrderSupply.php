<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Order\Domain\Exception\InvalidOrderQuantity;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Shared\Domain\SellableItem;
use App\Shared\Domain\VariantLabel;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'order_supply')]
#[ORM\Index(name: 'order_supply_product_idx', columns: ['product_id'])]
class OrderSupply
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\Column(type: 'takings')]
    private Takings $takings;

    #[ORM\ManyToOne(targetEntity: Order::class, inversedBy: 'supplies')]
    #[ORM\JoinColumn(name: 'order_id', nullable: false, onDelete: 'CASCADE')]
    private Order $order;

    #[ORM\Embedded(class: ItemKey::class, columnPrefix: false)]
    private ItemKey $itemKey;

    #[ORM\Column(length: 255)]
    private string $productName;

    #[ORM\Column]
    private int $quantity;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'cost_')]
    private Money $cost;

    public function __construct(Order $order, ItemKey $key, SellableItem $item, int $quantity, Money $cost)
    {
        if ($quantity < 1) {
            throw new InvalidOrderQuantity();
        }

        $this->id = new Ulid();
        $this->takings = Takings::at(new Ulid(), $quantity, $key);
        $this->order = $order;
        $this->itemKey = $key;
        $this->productName = $item->productName;
        $this->quantity = $this->takings->quantity();
        $this->cost = $cost;
    }

    public function isFor(ItemKey $key): bool
    {
        return $this->itemKey->equals($key);
    }

    public function add(Takings $taken, Money $cost): void
    {
        if ($taken->quantity() < 1) {
            throw new InvalidOrderQuantity();
        }

        $this->takings = $this->takings->plus($taken);
        $this->quantity = $this->takings->quantity();
        $this->cost = $this->cost->add($cost);
    }

    /**
     * @param callable(int, Money): ?Money $newCost
     */
    public function recost(callable $newCost): bool
    {
        $recosted = $newCost($this->quantity, $this->cost);
        if (null === $recosted) {
            return false;
        }
        $this->cost = $recosted;

        return true;
    }

    public function copyInto(Order $order): self
    {
        $copy = clone $this;
        $copy->id = new Ulid();
        $copy->takings = $this->takings;
        $copy->order = $order;

        return $copy;
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function takings(): Takings
    {
        return $this->takings;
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

    public function quantity(): int
    {
        return $this->quantity;
    }

    public function cost(): Money
    {
        return $this->cost;
    }
}
