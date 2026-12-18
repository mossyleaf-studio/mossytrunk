<?php

declare(strict_types=1);

namespace App\Sales\Application\DeleteChannel;

use App\Sales\Domain\ChannelRemoval;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class DeleteChannelHandler
{
    public function __construct(
        private SalesChannelRepository $channels,
        private ChannelRemoval $removal,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $channelId): void
    {
        $channel = $this->channels->get(Ulid::fromString($channelId));
        $this->removal->remove($channel);
        $this->transaction->saveChanges();
    }
}
