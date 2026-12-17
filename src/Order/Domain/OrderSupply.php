<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Order\Domain\Exception\InvalidOrderQuantity;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Shared\Domain\SellableItem;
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

    #[ORM\ManyToOne(targetEntity: Order::class, inversedBy: 'supplies')]
    #[ORM\JoinColumn(name: 'order_id', nullable: false, onDelete: 'CASCADE')]
    private Order $order;

    #[ORM\Column(type: UlidType::NAME)]
    private Ulid $productId;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $variant;

    #[ORM\Column(length: 255)]
    private string $label;

    #[ORM\Column]
    private int $quantity;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'cost_')]
    private Money $cost;

    #[ORM\Column(options: ['default' => 0])]
    private int $explained;

    #[ORM\Column(type: UlidType::NAME)]
    private Ulid $withdrawnAt;

    public function __construct(Order $order, Ulid $productId, SellableItem $item, int $quantity, Money $cost, int $explained = 0)
    {
        if ($quantity < 1) {
            throw new InvalidOrderQuantity();
        }

        $this->id = new Ulid();
        $this->order = $order;
        $this->productId = $productId;
        $this->variant = $item->variant;
        $this->label = $item->label();
        $this->quantity = $quantity;
        $this->cost = $cost;
        $this->explained = $explained;
        $this->withdrawnAt = $this->id;
    }

    public function isFor(ItemKey $key): bool
    {
        return new ItemKey($this->productId, $this->variant)->equals($key);
    }

    public function add(int $quantity, Money $cost, int $explained, Ulid $withdrawnAt): void
    {
        if ($quantity < 1) {
            throw new InvalidOrderQuantity();
        }

        $this->quantity += $quantity;
        $this->explained += $explained;
        $this->withdrawnAt = max($withdrawnAt, $this->withdrawnAt);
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
        $copy->order = $order;

        return $copy;
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function productId(): Ulid
    {
        return $this->productId;
    }

    public function variant(): ?string
    {
        return $this->variant;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function quantity(): int
    {
        return $this->quantity;
    }

    public function cost(): Money
    {
        return $this->cost;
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
