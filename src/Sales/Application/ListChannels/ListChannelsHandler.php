<?php

declare(strict_types=1);

namespace App\Sales\Application\ListChannels;

use App\Sales\Application\ChannelViews;
use App\Sales\Application\SalesChannelView;
use App\Sales\Domain\SalesChannelRepository;

final readonly class ListChannelsHandler
{
    public function __construct(
        private SalesChannelRepository $channels,
        private ChannelViews $views,
    ) {
    }

    /**
     * @return list<SalesChannelView>
     */
    public function __invoke(): array
    {
        return array_map($this->views->of(...), $this->channels->all());
    }
}
