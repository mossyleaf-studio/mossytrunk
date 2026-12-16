<?php

declare(strict_types=1);

namespace App\Sales\Application;

use App\Event\Domain\Event;
use App\Sales\Domain\SalesChannel;
use App\Sales\Domain\SalesChannelRepository;

final readonly class OrderChannel
{
    public function __construct(private SalesChannelRepository $channels)
    {
    }

    public function of(?string $service, ?Event $event): ?SalesChannel
    {
        $linked = null === $service ? null : $this->channels->linkedTo($service);

        return $linked ?? (null === $event ? null : $this->channels->main());
    }
}
