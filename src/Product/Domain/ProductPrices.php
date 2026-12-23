<?php

declare(strict_types=1);

namespace App\Product\Domain;

use App\Product\Domain\Exception\PriceFormatRequired;
use App\Product\Domain\Exception\SupplyIsNotSold;
use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Domain\Money;
use App\Shared\Domain\SellableItem;
use App\Shared\Domain\VariantLabel;
use Doctrine\Common\Collections\Collection;
use Symfony\Component\Uid\Ulid;

final class ProductPrices
{
    private readonly PriceHistory $history;

    /**
     * @param Collection<int, SellingPriceChange> $changes
     * @param Collection<int, ChannelPrice>       $channelPrices
     */
    public function __construct(
        private readonly Product $product,
        private readonly Collection $changes,
        private readonly Collection $channelPrices,
        private Money $headline,
        private readonly \Closure $keep,
    ) {
        $this->history = new PriceHistory($product, $changes);
    }

    /**
     * @return list<string>
     */
    public function formats(): array
    {
        return VariantLabel::formatsOf($this->product->variants(), $this->product->category()->variants());
    }

    public function formatOf(?string $formatOrVariant): string
    {
        return null === $formatOrVariant ? '' : VariantLabel::split($formatOrVariant, $this->product->category()->variants())[0] ?? '';
    }

    public function byFormat(): FormatPrices
    {
        return new FormatPrices($this->product, $this->changes, $this->channelPrices, $this, $this->history);
    }

    public function dated(): PriceHistory
    {
        return $this->history;
    }

    public function first(Money $price, \DateTimeImmutable $at): Money
    {
        foreach ($this->formats() ?: [''] as $format) {
            $this->history->add($price, $at, $format);
        }

        return $this->kept($price);
    }

    public function reprice(Money $price, \DateTimeImmutable $at, ?string $format = null): Money
    {
        $format = $this->chosen($format);
        if (!$this->current($format)->equals($price)) {
            $this->history->add($price, $at, $format);
            $this->reheadline();
        }

        return $price;
    }

    public function setOn(?Ulid $channelId, Money $price, \DateTimeImmutable $now, ?string $format = null): void
    {
        $this->assertSellable();
        if (null === $channelId) {
            $this->reprice($price, $now, $format);

            return;
        }

        if ($price->isNegative()) {
            throw new NegativeAmount('price');
        }

        $format = $this->chosen($format);
        $own = $this->channelPriceOn($channelId, $format);
        if (null === $own) {
            $this->channelPrices->add(new ChannelPrice($this->product, $channelId, $price, $format));
        } else {
            $own->change($price);
        }
    }

    public function followCurrentOn(Ulid $channelId, ?string $format = null): void
    {
        $own = $this->channelPriceOn($channelId, $this->chosen($format));
        if (null !== $own) {
            $this->channelPrices->removeElement($own);
        }
    }

    public function current(?string $formatOrVariant = null): Money
    {
        return $this->history->latest($this->formatOf($formatOrVariant))?->price() ?? $this->headline;
    }

    public function on(?Ulid $channelId, ?\DateTimeImmutable $soldAt = null, ?string $formatOrVariant = null): Money
    {
        $own = null === $channelId ? null : $this->channelPriceOn($channelId, $this->formatOf($formatOrVariant))?->price();

        return $own ?? (null === $soldAt ? $this->current($formatOrVariant) : $this->at($soldAt, $formatOrVariant));
    }

    public function sellableOn(?Ulid $channelId, ?string $variant, ?\DateTimeImmutable $soldAt = null): SellableItem
    {
        $this->assertSellable();
        $item = $this->product->sellable($variant);

        return $item->at($this->on($channelId, $soldAt, $item->variant));
    }

    public function at(\DateTimeImmutable $moment, ?string $formatOrVariant = null): Money
    {
        return $this->history->at($this->formatOf($formatOrVariant), $moment, $this->headline);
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
        return $this->history->all();
    }

    public function record(Money $price, \DateTimeImmutable $since, \DateTimeImmutable $now, ?string $format = null): Money
    {
        $format = $this->chosen($format);
        $this->history->record($price, $since, $now, $format);
        $this->reheadline();

        return $this->current($format);
    }

    public function amend(Ulid $changeId, Money $price, \DateTimeImmutable $since, \DateTimeImmutable $now): Money
    {
        $change = $this->history->amend($changeId, $price, $since, $now);
        $this->reheadline();

        return $this->current($change->format());
    }

    public function forget(Ulid $changeId): Money
    {
        $change = $this->history->forget($changeId);
        $this->reheadline();

        return $this->current($change->format());
    }

    public function headline(): Money
    {
        return $this->headline;
    }

    public function reheadline(): void
    {
        $this->kept(Money::cents(min(array_map(fn (string $format): int => $this->current($format)->amount(), $this->formats() ?: ['']))));
    }

    private function kept(Money $price): Money
    {
        $this->headline = $price;
        ($this->keep)($price);

        return $price;
    }

    private function chosen(?string $formatOrVariant): string
    {
        $formats = $this->formats();
        if ([] === $formats) {
            return '';
        }

        return VariantLabel::find($formats, $this->formatOf($formatOrVariant)) ?? throw new PriceFormatRequired($this->product->displayName());
    }

    private function assertSellable(): void
    {
        if ($this->product->isSupply()) {
            throw new SupplyIsNotSold($this->product->displayName());
        }
    }

    private function channelPriceOn(Ulid $channelId, string $format): ?ChannelPrice
    {
        return $this->channelPrices->findFirst(static fn (int $key, ChannelPrice $price): bool => $price->isOn($channelId) && $price->isFor($format));
    }
}
