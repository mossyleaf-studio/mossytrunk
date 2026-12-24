<?php

declare(strict_types=1);

namespace App\Stock\Domain;

use App\Identity\Domain\Workspace;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Shared\Domain\SellableItem;
use App\Stock\Domain\Exception\CountedTwice;
use App\Stock\Domain\Exception\EmptyStockCheck;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'stock_check')]
class StockCheck
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\Column(type: UlidType::NAME)]
    private Ulid $eventId;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $checkedAt;

    /** @var Collection<int, StockCheckLine> */
    #[ORM\OneToMany(targetEntity: StockCheckLine::class, mappedBy: 'check', cascade: ['persist'], orphanRemoval: true)]
    private Collection $lines;

    /**
     * @param list<StockCount> $counts
     */
    private function __construct(Workspace $workspace, Ulid $eventId, \DateTimeImmutable $checkedAt, array $counts)
    {
        if ([] === $counts) {
            throw new EmptyStockCheck();
        }

        $this->id = new Ulid();
        $this->workspace = $workspace;
        $this->eventId = $eventId;
        $this->checkedAt = $checkedAt;
        $this->lines = new ArrayCollection();

        $counted = [];
        foreach ($counts as $count) {
            $key = $count->item->id()->toRfc4122();
            $sellable = $count->item->product()->sellable($count->item->variant());
            $label = $sellable->label();
            if (isset($counted[$key])) {
                throw new CountedTwice($label);
            }
            $counted[$key] = $label;
            $correction = $count->item->correctTo($count->counted, $count->fallbackUnitCost, $checkedAt);
            $this->lines->add(new StockCheckLine($this, $count->item, $sellable->productName, $correction));
        }
    }

    /**
     * @param list<StockCount> $counts
     */
    public static function take(Workspace $workspace, Ulid $eventId, \DateTimeImmutable $checkedAt, array $counts): self
    {
        return new self($workspace, $eventId, $checkedAt, $counts);
    }

    public function explain(ItemKey $key, int $quantity): LotConsumption
    {
        $taken = 0;
        $cost = Money::zero();
        foreach ($this->lines as $line) {
            if ($line->isFor($key)) {
                $consumption = $line->explain($quantity - $taken);
                $taken += $consumption->quantity;
                $cost = $cost->add($consumption->cost);
            }
        }

        return new LotConsumption($taken, $cost);
    }

    public function move(ItemKey $key, SellableItem $to, bool $supply, Ulid $moment): void
    {
        $target = $to->key();
        foreach ($this->lines as $line) {
            if (null !== $target && $line->isFor($key)) {
                $line->moveTo($target, $to, $supply, $moment);
            }
        }
    }

    public function covers(ItemKey $key, Ulid $takenWith, ?ItemKey $item): bool
    {
        return null !== array_find($this->lines(), static fn (StockCheckLine $line): bool => $line->isFor($key) && $line->covers($takenWith, $item));
    }

    /**
     * @param \Closure(StockCheckLine): int $unitsOfOthers
     */
    public function release(ItemKey $key, Ulid $takenWith, ?ItemKey $item, \Closure $unitsOfOthers, int $limit): int
    {
        $released = 0;
        $spent = 0;
        foreach ($this->lines as $line) {
            if ($line->isFor($key) && $line->covers($takenWith, $item)) {
                $others = max(0, $unitsOfOthers($line) - $spent);
                $released += $line->release($others, $limit - $released);
                $spent += min($line->explainable(), $others);
            }
        }

        return $released;
    }

    public function lineCounting(ItemKey $key, Ulid $takenWith, ?ItemKey $item): ?StockCheckLine
    {
        return array_find($this->lines(), static fn (StockCheckLine $line): bool => $line->isFor($key) && $line->covers($takenWith, $item));
    }

    public function dismiss(Ulid $lineId): void
    {
        foreach ($this->lines as $line) {
            if ($line->id()->equals($lineId)) {
                $line->dismiss();

                return;
            }
        }

        throw new NotFound('stock_check_line', (string) $lineId);
    }

    public function unexplainedUnits(): int
    {
        return array_sum(array_map(static fn (StockCheckLine $line): int => $line->flagged(), $this->lines()));
    }

    public function consumedSupplies(): Money
    {
        return Money::sum(array_map(static fn (StockCheckLine $line): Money => $line->consumedCost(), $this->lines()));
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function eventId(): Ulid
    {
        return $this->eventId;
    }

    public function checkedAt(): \DateTimeImmutable
    {
        return $this->checkedAt;
    }

    /**
     * @return list<StockCheckLine>
     */
    public function lines(): array
    {
        return $this->lines->getValues();
    }

    public function workspace(): Workspace
    {
        return $this->workspace;
    }
}
