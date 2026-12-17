<?php

declare(strict_types=1);

namespace App\Design\Domain;

use App\Design\Domain\Exception\AlreadyDeclined;
use App\Design\Domain\Exception\SameProductTwice;
use App\Product\Domain\ProductType;
use App\Shared\Domain\Exception\NotFound;
use Doctrine\Common\Collections\Collection;
use Symfony\Component\Uid\Ulid;

final readonly class Declinations
{
    /**
     * @param Collection<int, Declination> $items
     */
    private function __construct(private Collection $items)
    {
    }

    /**
     * @param Collection<int, Declination> $items
     */
    public static function of(Collection $items): self
    {
        return new self($items);
    }

    /**
     * @return list<Declination>
     */
    public function all(): array
    {
        return array_values($this->items->toArray());
    }

    public function add(Declination $declination): void
    {
        $this->items->add($declination);
    }

    public function remove(Ulid $declinationId): void
    {
        $this->items->removeElement($this->declination($declinationId));
    }

    /**
     * @return list<Declination>
     */
    public function pending(): array
    {
        return array_values(array_filter($this->all(), static fn (Declination $declination): bool => !$declination->isProduced()));
    }

    public function isComplete(): bool
    {
        return !$this->items->isEmpty() && [] === $this->pending();
    }

    public function isReadyToValidate(): bool
    {
        $pending = $this->pending();

        return [] !== $pending && [] === array_filter($pending, static fn (Declination $declination): bool => [] !== $declination->pendingAdaptations());
    }

    public function hasProducts(): bool
    {
        return \count($this->pending()) < $this->items->count();
    }

    public function assertDistinctNames(): void
    {
        $names = [];
        foreach ($this->items as $declination) {
            $key = mb_strtolower($declination->displayName());
            if (isset($names[$key])) {
                throw new SameProductTwice($declination->displayName());
            }
            $names[$key] = true;
        }
    }

    public function assertNotDeclinedOn(Gabarit $gabarit): void
    {
        if ($this->items->exists(static fn (int $key, Declination $declination): bool => $declination->isOn($gabarit))) {
            throw new AlreadyDeclined($gabarit->name());
        }
    }

    public function declination(Ulid $declinationId): Declination
    {
        return $this->items->findFirst(static fn (int $key, Declination $declination): bool => $declination->id()->equals($declinationId))
            ?? throw new NotFound('adaptation', (string) $declinationId);
    }

    public function usesVariant(ProductType $type, string $label): bool
    {
        return $this->items->exists(static fn (int $key, Declination $declination): bool => $declination->gabarit()->type() === $type && $declination->usesVariant($label));
    }

    public function renameVariant(ProductType $type, string $from, string $to): void
    {
        foreach ($this->items as $declination) {
            if ($declination->gabarit()->type() === $type) {
                $declination->renameVariant($from, $to);
            }
        }
    }
}
