<?php

declare(strict_types=1);

namespace App\Sales\Application\AddChannelCost;

use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\ChannelCostKind;
use Symfony\Component\Uid\Ulid;

final readonly class AddChannelCostHandler
{
    public function __construct(
        private SalesChannelRepository $channels,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $channelId, string $label, ChannelCostKind $kind, int $amount): Ulid
    {
        $cost = $this->channels->get(Ulid::fromString($channelId))->addCost($label, $kind, $amount);
        $this->transaction->saveChanges();

        return $cost->id();
    }
}
