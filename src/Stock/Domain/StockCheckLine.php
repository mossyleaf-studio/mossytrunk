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
    private int $dismissedUnits = 0;

    #[ORM\Column(options: ['default' => false])]
    private bool $supply;

    #[ORM\Column(type: 'item_moves')]
    private ItemMoves $moves;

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
        $this->moves = new ItemMoves();
    }

    public function explain(int $wanted): LotConsumption
    {
        $taken = max(0, min($wanted, $this->unexplained));
        $explainedBefore = $this->explained();
        $this->unexplained -= $taken;

        return new LotConsumption($taken, $this->lossOfFirst($explainedBefore + $taken)->subtract($this->lossOfFirst($explainedBefore)));
    }

    public function release(int $explainedByOthers, int $limit): int
    {
        $released = max(0, min($limit, $this->explained() - min($this->explainable(), $explainedByOthers)));
        $this->unexplained += $released;

        return $released;
    }

    public function widen(int $units, int $takenLater): int
    {
        $fromStock = max(0, $takenLater - $this->explained());
        $missingBefore = $this->missing();
        $this->expected += $units;
        $this->unexplained += $this->missing() - $missingBefore;

        return $this->explain($fromStock)->quantity;
    }

    public function narrow(int $units): Narrowing
    {
        $explainedBefore = $this->explained();
        $missingBefore = $this->missing();
        $this->expected -= $units;
        $dropped = $missingBefore - $this->missing();
        $fromUnexplained = min($dropped, $this->unexplained);
        $this->unexplained -= $fromUnexplained;
        $released = min($dropped - $fromUnexplained, $explainedBefore);
        $this->dismissedUnits -= $dropped - $fromUnexplained - $released;

        return new Narrowing($explainedBefore - $released, $released);
    }

    public function dismiss(): void
    {
        if (0 === $this->flagged()) {
            throw new NothingToResolve();
        }

        $this->dismissedUnits += $this->unexplained;
        $this->unexplained = 0;
    }

    public function covers(Ulid $takenWith, ?ItemKey $item): bool
    {
        return null === $item || $item->equals($this->itemAt($takenWith));
    }

    private function itemAt(Ulid $moment): ItemKey
    {
        return $this->moves->itemAt($moment, new ItemKey($this->productId, $this->variant));
    }

    public function moveTo(SellableItem $to, bool $supply, Ulid $moment): void
    {
        $this->moves = $this->moves->from(new ItemKey($this->productId, $this->variant), $moment);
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

    public function explainable(): int
    {
        return $this->missing() - $this->dismissedUnits;
    }

    private function explained(): int
    {
        return $this->missing() - $this->unexplained - $this->dismissedUnits;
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
        return $this->dismissedUnits > 0;
    }
}
