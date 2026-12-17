<?php

declare(strict_types=1);

namespace App\Sales\Domain;

use App\Sales\Domain\Exception\MainChannelKept;

final readonly class ChannelRemoval
{
    public function __construct(private SalesChannelRepository $channels)
    {
    }

    public function remove(SalesChannel $channel): void
    {
        if ($channel->isMain()) {
            throw new MainChannelKept($channel->name());
        }

        $this->channels->remove($channel);
    }
}
