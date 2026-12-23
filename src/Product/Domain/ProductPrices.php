<?php

declare(strict_types=1);

namespace App\Product\Domain;

use App\Product\Domain\Exception\LastPriceKept;
use App\Product\Domain\Exception\PriceDatedInTheFuture;
use App\Product\Domain\Exception\PriceFormatRequired;
use App\Product\Domain\Exception\SupplyIsNotSold;
use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\Money;
use App\Shared\Domain\SellableItem;
use App\Shared\Domain\VariantLabel;
use Doctrine\Common\Collections\Collection;
use Symfony\Component\Uid\Ulid;

final class ProductPrices
{
    /**
     * @param Collection<int, SellingPriceChange> $history
     * @param Collection<int, ChannelPrice>       $channelPrices
     */
    public function __construct(
        private readonly Product $product,
        private readonly Collection $history,
        private readonly Collection $channelPrices,
        private Money $headline,
        private readonly \Closure $keep,
    ) {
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
        return new FormatPrices($this->product, $this->history, $this->channelPrices, $this);
    }

    public function first(Money $price, \DateTimeImmutable $at): Money
    {
        $this->assertValid($price);
        foreach ($this->formats() ?: [''] as $format) {
            $this->open($price, $at, $format);
        }

        return $this->kept($price);
    }

    public function reprice(Money $price, \DateTimeImmutable $at, ?string $format = null): Money
    {
        $this->assertValid($price);
        $format = $this->chosen($format);
        if (!$this->current($format)->equals($price)) {
            $this->open($price, $at, $format);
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
        $history = $this->historyOf($this->formatOf($formatOrVariant));
        $latest = end($history);

        return false === $latest ? $this->headline : $latest->price();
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
        return PriceHistoryLookup::at($this->historyOf($this->formatOf($formatOrVariant)), $moment, $this->headline);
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

    /**
     * @return list<SellingPriceChange> sorted by date, those of the product without formats when the format has none
     */
    public function historyOf(string $format): array
    {
        $own = array_values(array_filter($this->history(), static fn (SellingPriceChange $change): bool => $change->isFor($format)));

        return [] !== $own || '' === $format ? $own : $this->historyOf('');
    }

    public function open(Money $price, \DateTimeImmutable $at, string $format): void
    {
        $this->assertValid($price);
        $this->history->add(new SellingPriceChange($this->product, $price, $at, $format));
    }

    public function restate(Money $price, string $format): void
    {
        $this->assertValid($price);
        $first = $this->historyOf($format)[0] ?? null;
        $first?->amend($price, $first->since());
    }

    public function record(Money $price, \DateTimeImmutable $since, \DateTimeImmutable $now, ?string $format = null): Money
    {
        $this->assertPast($price, $since, $now);
        $format = $this->chosen($format);
        $this->open($price, $since, $format);
        $this->reheadline();

        return $this->current($format);
    }

    public function amend(Ulid $changeId, Money $price, \DateTimeImmutable $since, \DateTimeImmutable $now): Money
    {
        $this->assertPast($price, $since, $now);
        $change = $this->change($changeId);
        $change->amend($price, $since);
        $this->reheadline();

        return $this->current($change->format());
    }

    public function forget(Ulid $changeId): Money
    {
        $change = $this->change($changeId);
        if (1 === \count($this->historyOf($change->format()))) {
            throw new LastPriceKept();
        }

        $this->history->removeElement($change);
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

    private function change(Ulid $changeId): SellingPriceChange
    {
        return $this->history->findFirst(static fn (int $key, SellingPriceChange $change): bool => $change->id()->equals($changeId))
            ?? throw new NotFound('price', (string) $changeId);
    }

    private function assertValid(Money $price): void
    {
        if ($price->isNegative()) {
            throw new NegativeAmount('selling_price');
        }
        $this->assertSold($price);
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
