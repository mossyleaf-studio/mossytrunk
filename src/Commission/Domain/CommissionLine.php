<?php

declare(strict_types=1);

namespace App\Commission\Domain;

use App\Commission\Domain\Exception\EmptyCommissionLineName;
use App\Commission\Domain\Exception\NegativeCommissionPrice;
use App\Commission\Domain\Exception\NonPositiveCommissionQuantity;
use App\Shared\Domain\Money;
use App\Shared\Domain\OptionalText;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'commission_line')]
class CommissionLine
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Commission::class, inversedBy: 'lines')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Commission $commission;

    #[ORM\Column(length: 255)]
    private string $name;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $details;

    #[ORM\Column]
    private int $quantity;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'unit_price_')]
    private Money $unitPrice;

    #[ORM\Column]
    private int $position;

    public function __construct(Commission $commission, CommissionItem $item, int $position)
    {
        $name = trim($item->name);
        if ('' === $name) {
            throw new EmptyCommissionLineName();
        }
        if ($item->quantity < 1) {
            throw new NonPositiveCommissionQuantity();
        }
        if ($item->unitPrice->isNegative()) {
            throw new NegativeCommissionPrice();
        }

        $this->id = new Ulid();
        $this->commission = $commission;
        $this->name = $name;
        $this->details = OptionalText::of($item->details);
        $this->quantity = $item->quantity;
        $this->unitPrice = $item->unitPrice;
        $this->position = $position;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function details(): ?string
    {
        return $this->details;
    }

    public function quantity(): int
    {
        return $this->quantity;
    }

    public function unitPrice(): Money
    {
        return $this->unitPrice;
    }

    public function total(): Money
    {
        return $this->unitPrice->multiply($this->quantity);
    }
}
