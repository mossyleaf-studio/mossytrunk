<?php

declare(strict_types=1);

namespace App\Product\Domain;

use App\Shared\Domain\Money;
use App\Shared\Domain\VariantLabel;
use Doctrine\Common\Collections\Collection;

final readonly class FormatPrices
{
    /**
     * @param Collection<int, SellingPriceChange> $history
     * @param Collection<int, ChannelPrice>       $channelPrices
     */
    public function __construct(
        private Product $product,
        private Collection $history,
        private Collection $channelPrices,
        private ProductPrices $prices,
        private PriceHistory $dated,
    ) {
    }

    /**
     * @param array<string, int> $given cents by format
     */
    public function start(array $given): void
    {
        foreach ($this->prices->formats() as $format) {
            $price = self::givenFor($given, $format);
            if (null !== $price) {
                $this->dated->restate(Money::cents($price), $format);
            }
        }
        $this->prices->reheadline();
    }

    /**
     * @param array<string, int> $given cents by format
     */
    public function align(array $given, \DateTimeImmutable $now): void
    {
        $formats = $this->prices->formats();
        if ([] === $formats) {
            $this->collapse();
        } else {
            $this->spread($formats, $given, $now);
        }
        $this->prices->reheadline();
    }

    public function carry(ProductPrices $source, ?string $from, ?string $to): void
    {
        $sourceFormat = $source->formatOf($from);
        $format = $this->prices->formatOf($to);
        $history = $source->dated()->of($sourceFormat);
        $channelPrices = array_filter($source->channelPrices(), static fn (ChannelPrice $price): bool => $price->isFor($sourceFormat));

        foreach ($this->history->filter(static fn (SellingPriceChange $change): bool => $change->isFor($format)) as $change) {
            $this->history->removeElement($change);
        }
        $this->copy($history, $channelPrices, $format);
    }

    public function rename(string $from, string $to): void
    {
        foreach ([...$this->history, ...$this->channelPrices] as $priced) {
            if ($priced->isFor($from)) {
                $priced->relabel($to);
            }
        }
    }

    /**
     * @param non-empty-list<string> $formats
     * @param array<string, int>     $given
     */
    private function spread(array $formats, array $given, \DateTimeImmutable $now): void
    {
        $base = array_values(array_filter($this->dated->all(), static fn (SellingPriceChange $change): bool => $change->isFor('')));
        $baseChannels = array_filter($this->prices->channelPrices(), static fn (ChannelPrice $price): bool => $price->isFor(''));
        foreach ($formats as $format) {
            $price = self::givenFor($given, $format);
            if (!$this->history->exists(static fn (int $key, SellingPriceChange $change): bool => $change->isFor($format))) {
                if ([] === $base) {
                    $this->dated->add(null === $price ? $this->unasked($format) : Money::cents($price), $now, $format);
                    continue;
                }
                $this->copy($base, $baseChannels, $format);
            }
            if (null !== $price) {
                $this->prices->reprice(Money::cents($price), $now, $format);
            }
        }
        $this->keepOnly($formats);
    }

    private function collapse(): void
    {
        if (!$this->history->exists(static fn (int $key, SellingPriceChange $change): bool => $change->isFor(''))) {
            $headline = $this->prices->headline();
            $history = $this->dated->all();
            $kept = array_find($history, fn (SellingPriceChange $change): bool => true === $this->dated->latest($change->format())?->price()->equals($headline)) ?? $history[0] ?? null;
            if (null !== $kept) {
                $this->rename($kept->format(), '');
            }
        }
        $this->keepOnly(['']);
    }

    private function unasked(string $format): Money
    {
        return $this->product->isSupply() ? Money::zero() : $this->product->category()->usualPrice($format) ?? $this->prices->headline();
    }

    /**
     * @param list<SellingPriceChange>       $history
     * @param array<array-key, ChannelPrice> $channelPrices
     */
    private function copy(array $history, array $channelPrices, string $format): void
    {
        foreach ($history as $change) {
            $this->history->add(new SellingPriceChange($this->product, $change->price(), $change->since(), $format));
        }
        foreach ($channelPrices as $price) {
            $this->channelPrices->add(new ChannelPrice($this->product, $price->channelId(), $price->price(), $format));
        }
    }

    /**
     * @param non-empty-list<string> $formats
     */
    private function keepOnly(array $formats): void
    {
        foreach ([$this->history, $this->channelPrices] as $rows) {
            foreach ($rows->toArray() as $row) {
                if (!array_any($formats, static fn (string $format): bool => $row->isFor($format))) {
                    $rows->removeElement($row);
                }
            }
        }
    }

    /**
     * @param array<string, int> $given
     */
    private static function givenFor(array $given, string $format): ?int
    {
        return array_find($given, static fn (int $cents, int|string $name): bool => VariantLabel::same((string) $name, $format));
    }
}
