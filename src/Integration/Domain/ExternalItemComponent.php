<?php

declare(strict_types=1);

namespace App\Integration\Domain;

use App\Shared\Domain\ItemKey;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'external_item_component')]
#[ORM\Index(name: 'external_item_component_product_idx', columns: ['product_id'])]
class ExternalItemComponent
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: ExternalItem::class, inversedBy: 'components')]
    #[ORM\JoinColumn(name: 'external_item_id', nullable: false, onDelete: 'CASCADE')]
    private ExternalItem $item;

    #[ORM\Embedded(class: ItemKey::class, columnPrefix: false)]
    private ItemKey $itemKey;

    #[ORM\Column]
    private int $quantity;

    public function __construct(ExternalItem $item, ItemKey $key, int $quantity)
    {
        $this->id = new Ulid();
        $this->item = $item;
        $this->itemKey = $key;
        $this->quantity = $quantity;
    }

    public function isFor(ItemKey $key): bool
    {
        return $this->itemKey->equals($key);
    }

    public function absorb(int $quantity): void
    {
        $this->quantity += $quantity;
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

    public function quantity(): int
    {
        return $this->quantity;
    }
}
