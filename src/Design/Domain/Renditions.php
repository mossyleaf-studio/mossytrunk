<?php

declare(strict_types=1);

namespace App\Design\Domain;

use App\Design\Domain\Exception\AlreadyDeclined;
use App\Design\Domain\Exception\SameProductTwice;
use App\Shared\Domain\Exception\NotFound;
use Doctrine\Common\Collections\Collection;
use Symfony\Component\Uid\Ulid;

final readonly class Renditions
{
    /**
     * @param Collection<int, Rendition> $items
     */
    private function __construct(private Collection $items)
    {
    }

    /**
     * @param Collection<int, Rendition> $items
     */
    public static function of(Collection $items): self
    {
        return new self($items);
    }

    /**
     * @return list<Rendition>
     */
    public function all(): array
    {
        return array_values($this->items->toArray());
    }

    public function add(Rendition $rendition): void
    {
        $this->items->add($rendition);
    }

    public function remove(Ulid $renditionId): void
    {
        $this->items->removeElement($this->rendition($renditionId));
    }

    /**
     * @return list<Rendition>
     */
    public function pending(): array
    {
        return array_values(array_filter($this->all(), static fn (Rendition $rendition): bool => !$rendition->isProduced()));
    }

    public function isComplete(): bool
    {
        return !$this->items->isEmpty() && [] === $this->pending();
    }

    public function isReadyToValidate(): bool
    {
        $pending = $this->pending();

        return [] !== $pending && [] === array_filter($pending, static fn (Rendition $rendition): bool => [] !== $rendition->pendingAdaptations());
    }

    /**
     * @return list<Ulid>
     */
    public function productIds(): array
    {
        $ids = [];
        foreach ($this->items as $rendition) {
            $productId = $rendition->productId();
            if (null !== $productId) {
                $ids[] = $productId;
            }
        }

        return $ids;
    }

    public function hasProducts(): bool
    {
        return \count($this->pending()) < $this->items->count();
    }

    public function nameApart(Format $format): void
    {
        $sharing = array_filter($this->all(), static fn (Rendition $rendition): bool => $rendition->format()->category()->id()->equals($format->category()->id()));
        if (\count($sharing) < 2) {
            return;
        }
        foreach ($sharing as $rendition) {
            $rendition->nameAfterFormat();
        }
    }

    public function assertDistinctNames(): void
    {
        $names = [];
        foreach ($this->items as $rendition) {
            $key = mb_strtolower($rendition->displayName());
            if (isset($names[$key])) {
                throw new SameProductTwice($rendition->displayName());
            }
            $names[$key] = true;
        }
    }

    public function assertNotDeclinedOn(Format $format): void
    {
        if ($this->items->exists(static fn (int $key, Rendition $rendition): bool => $rendition->isOn($format))) {
            throw new AlreadyDeclined($format->name());
        }
    }

    public function rendition(Ulid $renditionId): Rendition
    {
        return $this->items->findFirst(static fn (int $key, Rendition $rendition): bool => $rendition->id()->equals($renditionId))
            ?? throw new NotFound('rendition', (string) $renditionId);
    }
}
