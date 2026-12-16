<?php

declare(strict_types=1);

namespace App\Sales\Application;

use App\Integration\Application\Connectors;
use App\Product\Domain\Product;
use App\Sales\Domain\ChannelCost;
use App\Sales\Domain\SalesChannel;

final readonly class ChannelViews
{
    public function __construct(private Connectors $connectors)
    {
    }

    public function of(SalesChannel $channel): SalesChannelView
    {
        return new SalesChannelView(
            (string) $channel->id(),
            $channel->name(),
            $channel->service(),
            null === $channel->service() ? null : $this->connectors->labelOf($channel->service()),
            $channel->kind()->value,
            $channel->isMain(),
            array_map(static fn (Product $supply): array => ['id' => (string) $supply->id(), 'name' => $supply->displayName(), 'variants' => $supply->variants()], $channel->supplies()),
            array_map(static fn (ChannelCost $cost): array => ['id' => (string) $cost->id(), 'label' => $cost->label(), 'kind' => $cost->kind()->value, 'amount' => $cost->amount()], $channel->costs()),
        );
    }
}
