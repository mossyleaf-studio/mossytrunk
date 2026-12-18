<?php

declare(strict_types=1);

namespace App\Product\Application;

use App\Product\Domain\Product;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Domain\Money;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class ChannelPricing
{
    public function __construct(private SalesChannelRepository $channels, private ClockInterface $clock)
    {
    }

    /**
     * @param array<string, ?int> $pricesByChannel
     */
    public function assign(Product $product, array $pricesByChannel): void
    {
        foreach ($pricesByChannel as $channelId => $cents) {
            $channel = $this->channels->get(Ulid::fromString($channelId));
            if (null === $cents) {
                $product->prices()->followCurrentOn($channel->id());
            } else {
                $product->prices()->setOn($channel->isMain() ? null : $channel->id(), Money::cents($cents), $this->clock->now());
            }
        }
    }
}
