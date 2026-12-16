<?php

declare(strict_types=1);

namespace App\Sales\Application\GetChannel;

use App\Sales\Application\ChannelViews;
use App\Sales\Application\SalesChannelView;
use App\Sales\Domain\SalesChannelRepository;
use Symfony\Component\Uid\Ulid;

final readonly class GetChannelHandler
{
    public function __construct(
        private SalesChannelRepository $channels,
        private ChannelViews $views,
    ) {
    }

    public function __invoke(string $channelId): SalesChannelView
    {
        return $this->views->of($this->channels->get(Ulid::fromString($channelId)));
    }
}
