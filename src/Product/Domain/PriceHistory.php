<?php

declare(strict_types=1);

namespace App\Product\Domain;

use App\Product\Domain\Exception\LastPriceKept;
use App\Product\Domain\Exception\PriceDatedInTheFuture;
use App\Product\Domain\Exception\SupplyIsNotSold;
use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Money;
use Doctrine\Common\Collections\Collection;
use Symfony\Component\Uid\Ulid;

final readonly class PriceHistory
{
    /**
     * @param Collection<int, SellingPriceChange> $changes
     */
    public function __construct(
        private Product $product,
        private Collection $changes,
    ) {
    }

    /**
     * @return list<SellingPriceChange> sorted by date
     */
    public function all(): array
    {
        $changes = array_values($this->changes->toArray());
        usort($changes, static fn (SellingPriceChange $a, SellingPriceChange $b): int => [$a->since(), (string) $a->id()] <=> [$b->since(), (string) $b->id()]);

        return $changes;
    }

    /**
     * @return list<SellingPriceChange> sorted by date, those of the product without formats when the format has none
     */
    public function of(string $format): array
    {
        $own = array_values(array_filter($this->all(), static fn (SellingPriceChange $change): bool => $change->isFor($format)));

        return [] !== $own || '' === $format ? $own : $this->of('');
    }

    public function latest(string $format): ?SellingPriceChange
    {
        $changes = $this->of($format);

        return array_pop($changes);
    }

    public function at(string $format, \DateTimeImmutable $moment, Money $fallback): Money
    {
        return PriceHistoryLookup::at($this->of($format), $moment, $fallback);
    }

    public function add(Money $price, \DateTimeImmutable $at, string $format): void
    {
        $this->assertValid($price);
        $this->changes->add(new SellingPriceChange($this->product, $price, $at, $format));
    }

    public function restate(Money $price, string $format): void
    {
        $this->assertValid($price);
        $first = $this->of($format)[0] ?? null;
        $first?->amend($price, $first->since());
    }

    public function record(Money $price, \DateTimeImmutable $since, \DateTimeImmutable $now, string $format): void
    {
        $this->assertValid($price);
        $this->assertPast($since, $now);
        $this->add($price, $since, $format);
    }

    public function amend(Ulid $changeId, Money $price, \DateTimeImmutable $since, \DateTimeImmutable $now): SellingPriceChange
    {
        $this->assertValid($price);
        $this->assertPast($since, $now);
        $change = $this->change($changeId);
        $change->amend($price, $since);

        return $change;
    }

    public function forget(Ulid $changeId): SellingPriceChange
    {
        $change = $this->change($changeId);
        if (1 === \count($this->of($change->format()))) {
            throw new LastPriceKept();
        }
        $this->changes->removeElement($change);

        return $change;
    }

    private function change(Ulid $changeId): SellingPriceChange
    {
        return $this->changes->findFirst(static fn (int $key, SellingPriceChange $change): bool => $change->id()->equals($changeId))
            ?? throw new NotFound('price', (string) $changeId);
    }

    private function assertValid(Money $price): void
    {
        if ($price->isNegative()) {
            throw new NegativeAmount('selling_price');
        }
        if ($this->product->isSupply() && !$price->isZero()) {
            throw new SupplyIsNotSold($this->product->displayName());
        }
    }

    private function assertPast(\DateTimeImmutable $since, \DateTimeImmutable $now): void
    {
        if ($since > $now) {
            throw new PriceDatedInTheFuture();
        }
    }
}
