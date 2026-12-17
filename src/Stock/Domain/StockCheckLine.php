<?php

declare(strict_types=1);

namespace App\Stock\Domain;

use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Shared\Domain\SellableItem;
use App\Stock\Domain\Exception\NothingToResolve;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'stock_check_line')]
#[ORM\Index(name: 'stock_check_line_product_idx', columns: ['product_id'])]
class StockCheckLine
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: StockCheck::class, inversedBy: 'lines')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private StockCheck $check;

    #[ORM\Column(type: UlidType::NAME)]
    private Ulid $productId;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $variant;

    #[ORM\Column(length: 255)]
    private string $label;

    #[ORM\Column]
    private int $expected;

    #[ORM\Column]
    private int $counted;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'loss_cost_')]
    private Money $lossCost;

    #[ORM\Column]
    private int $unexplained;

    #[ORM\Column]
    private bool $dismissed = false;

    #[ORM\Column(options: ['default' => false])]
    private bool $supply;

    public function __construct(StockCheck $check, StockItem $item, string $label, StockCorrection $correction)
    {
        $this->id = new Ulid();
        $this->check = $check;
        $this->productId = $item->product()->id();
        $this->variant = $item->variant();
        $this->label = $label;
        $this->expected = $correction->expected;
        $this->counted = $correction->counted;
        $this->lossCost = $correction->lossCost;
        $this->unexplained = $correction->missing();
        $this->supply = $item->product()->isSupply();
    }

    public function explain(int $wanted): LotConsumption
    {
        $taken = min($wanted, $this->unexplained);
        $explainedBefore = $this->missing() - $this->unexplained;
        $this->unexplained -= $taken;

        return new LotConsumption($taken, $this->lossOfFirst($explainedBefore + $taken)->subtract($this->lossOfFirst($explainedBefore)));
    }

    public function release(int $explainedByOthers, int $limit): int
    {
        if ($this->dismissed) {
            return 0;
        }

        $released = max(0, min($limit, $this->missing() - $this->unexplained - min($this->missing(), $explainedByOthers)));
        $this->unexplained += $released;

        return $released;
    }

    public function dismiss(): void
    {
        if (0 === $this->flagged()) {
            throw new NothingToResolve();
        }

        $this->unexplained = 0;
        $this->dismissed = true;
    }

    public function moveTo(SellableItem $to, bool $supply): void
    {
        $this->productId = $to->productId ?? throw new \LogicException('A line moves onto a known product.');
        $this->variant = $to->variant;
        $this->label = $to->label();
        $this->supply = $supply;
    }

    public function isFor(ItemKey $key): bool
    {
        return new ItemKey($this->productId, $this->variant)->equals($key);
    }

    public function missing(): int
    {
        return max(0, $this->expected - $this->counted);
    }

    public function surplus(): int
    {
        return max(0, $this->counted - $this->expected);
    }

    private function lossOfFirst(int $units): Money
    {
        return 0 === $this->missing() ? Money::zero() : $this->lossCost->prorate($units, $this->missing());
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

    public function expected(): int
    {
        return $this->expected;
    }

    public function counted(): int
    {
        return $this->counted;
    }

    public function lossCost(): Money
    {
        return $this->lossCost;
    }

    public function unexplained(): int
    {
        return $this->unexplained;
    }

    public function isSupply(): bool
    {
        return $this->supply;
    }

    public function flagged(): int
    {
        return $this->supply ? 0 : $this->unexplained;
    }

    public function consumed(): int
    {
        return $this->supply ? $this->unexplained : 0;
    }

    public function consumedCost(): Money
    {
        return $this->lossOfFirst($this->missing())->subtract($this->lossOfFirst($this->missing() - $this->consumed()));
    }

    public function isDismissed(): bool
    {
        return $this->dismissed;
    }
}
