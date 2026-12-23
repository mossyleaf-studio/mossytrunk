<?php

declare(strict_types=1);

namespace App\Product\Application\BatchUpdateProducts;

use App\Product\Domain\Product;
use App\Sales\Domain\PriceAdjustment;
use App\Sales\Domain\SalesChannel;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Domain\Money;
use Symfony\Component\Uid\Ulid;

final readonly class ChannelRepricing
{
    private function __construct(
        private ChannelPriceChange $change,
        private ?SalesChannel $target,
        private ?SalesChannel $source,
        private PriceAdjustment $adjustment,
        private SellingRepricing $selling,
        private \DateTimeImmutable $now,
    ) {
    }

    public static function of(ChannelPriceChange $change, SalesChannelRepository $channels, SellingRepricing $selling, \DateTimeImmutable $now): self
    {
        $channel = static fn (?string $id): ?SalesChannel => null === $id ? null : $channels->get(Ulid::fromString($id));
        $adjustment = 0 !== $change->adjustmentBasisPoints
            ? PriceAdjustment::byBasisPoints($change->adjustmentBasisPoints)
            : PriceAdjustment::byCents($change->adjustmentCents);

        return new self($change, $channel($change->channelId), $channel($change->sourceChannelId), $adjustment, $selling, $now);
    }

    public function applyTo(Product $product, string $format): void
    {
        if (ChannelPriceMode::SellingPrice === $this->change->mode) {
            if (null !== $this->target) {
                $product->prices()->followCurrentOn($this->target->id(), $format);
            }

            return;
        }

        $price = ChannelPriceMode::Fixed === $this->change->mode
            ? Money::cents($this->change->priceCents ?? 0)
            : $this->adjustment->applyTo($product->prices()->on($this->source?->id(), formatOrVariant: $format));

        if (null === $this->target || $this->target->isMain()) {
            $this->selling->reprice($product, $price, $format);
        } else {
            $product->prices()->setOn($this->target->id(), $price, $this->now, $format);
        }
    }
}
