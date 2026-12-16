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

final readonly class ProductPrices
{
    /**
     * @param Collection<int, SellingPriceChange> $history
     * @param Collection<int, ChannelPrice>       $channelPrices
     */
    public function __construct(
        private Product $product,
        private Collection $history,
        private Collection $channelPrices,
        private Money $current,
    ) {
    }

    public function first(Money $price, \DateTimeImmutable $at): Money
    {
        $this->assertValid($price);

        return $this->open($price, $at);
    }

    public function reprice(Money $price, \DateTimeImmutable $at): Money
    {
        $this->assertValid($price);

        return $this->current->equals($price) ? $this->current : $this->open($price, $at);
    }

    public function setOn(Ulid $channelId, Money $price): void
    {
        if ($price->isNegative()) {
            throw new NegativeAmount('price');
        }

        $own = $this->channelPriceOn($channelId);
        if (null === $own) {
            $this->channelPrices->add(new ChannelPrice($this->product, $channelId, $price));
        } else {
            $own->change($price);
        }
    }

    public function followCurrentOn(Ulid $channelId): void
    {
        $own = $this->channelPriceOn($channelId);
        if (null !== $own) {
            $this->channelPrices->removeElement($own);
        }
    }

    public function on(?Ulid $channelId, ?\DateTimeImmutable $soldAt = null): Money
    {
        $own = null === $channelId ? null : $this->channelPriceOn($channelId)?->price();

        return $own ?? (null === $soldAt ? $this->current : $this->at($soldAt));
    }

    public function at(\DateTimeImmutable $moment): Money
    {
        return PriceHistoryLookup::at($this->history(), $moment, $this->current);
    }

    /**
     * @return list<ChannelPrice>
     */
    public function channelPrices(): array
    {
        return array_values($this->channelPrices->toArray());
    }

    /**
     * @return list<SellingPriceChange>
     */
    public function history(): array
    {
        $history = array_values($this->history->toArray());
        usort($history, static fn (SellingPriceChange $a, SellingPriceChange $b): int => [$a->since(), (string) $a->id()] <=> [$b->since(), (string) $b->id()]);

        return $history;
    }

    public function record(Money $price, \DateTimeImmutable $since, \DateTimeImmutable $now): Money
    {
        $this->assertPast($price, $since, $now);
        $this->history->add(new SellingPriceChange($this->product, $price, $since));

        return $this->latest();
    }

    public function amend(Ulid $changeId, Money $price, \DateTimeImmutable $since, \DateTimeImmutable $now): Money
    {
        $this->assertPast($price, $since, $now);
        $this->change($changeId)->amend($price, $since);

        return $this->latest();
    }

    public function forget(Ulid $changeId): Money
    {
        if (1 === $this->history->count()) {
            throw new LastPriceKept();
        }

        $this->history->removeElement($this->change($changeId));

        return $this->latest();
    }

    private function channelPriceOn(Ulid $channelId): ?ChannelPrice
    {
        return $this->channelPrices->findFirst(static fn (int $key, ChannelPrice $price): bool => $price->isOn($channelId));
    }

    private function change(Ulid $changeId): SellingPriceChange
    {
        return $this->history->findFirst(static fn (int $key, SellingPriceChange $change): bool => $change->id()->equals($changeId))
            ?? throw new NotFound('price', (string) $changeId);
    }

    private function latest(): Money
    {
        $history = $this->history();
        $latest = end($history);

        return false === $latest ? $this->current : $latest->price();
    }

    private function assertValid(Money $price): void
    {
        if ($price->isNegative()) {
            throw new NegativeAmount('selling_price');
        }
        $this->assertSold($price);
    }

    private function open(Money $price, \DateTimeImmutable $at): Money
    {
        $this->history->add(new SellingPriceChange($this->product, $price, $at));

        return $price;
    }

    private function assertPast(Money $price, \DateTimeImmutable $since, \DateTimeImmutable $now): void
    {
        $this->assertValid($price);
        if ($since > $now) {
            throw new PriceDatedInTheFuture();
        }
    }

    private function assertSold(Money $price): void
    {
        if ($this->product->isSupply() && !$price->isZero()) {
            throw new SupplyIsNotSold($this->product->displayName());
        }
    }
}
