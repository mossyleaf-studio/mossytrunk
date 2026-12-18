<?php

declare(strict_types=1);

namespace App\Sales\Application\ReviseChannelCost;

use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\ChannelCostKind;
use Symfony\Component\Uid\Ulid;

final readonly class ReviseChannelCostHandler
{
    public function __construct(
        private SalesChannelRepository $channels,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $channelId, string $costId, string $label, ChannelCostKind $kind, int $amount): void
    {
        $this->channels->get(Ulid::fromString($channelId))->reviseCost(Ulid::fromString($costId), $label, $kind, $amount);
        $this->transaction->saveChanges();
    }
}
