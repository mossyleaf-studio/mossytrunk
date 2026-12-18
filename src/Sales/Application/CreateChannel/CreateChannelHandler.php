<?php

declare(strict_types=1);

namespace App\Sales\Application\CreateChannel;

use App\Sales\Application\ChannelAvailability;
use App\Sales\Domain\ChannelKind;
use App\Sales\Domain\SalesChannel;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Application\Transaction;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\OptionalText;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class CreateChannelHandler
{
    public function __construct(
        private SalesChannelRepository $channels,
        private ChannelAvailability $availability,
        private WorkspaceContext $workspace,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $name, ChannelKind $kind, ?string $service): Ulid
    {
        $service = OptionalText::of($service);
        $this->availability->assertNameFree($name);
        $this->availability->assertServiceFree($service);

        $channel = SalesChannel::open($this->workspace->current(), $name, $this->clock->now(), $kind, $service);
        $this->channels->add($channel);
        $this->transaction->saveChanges();

        return $channel->id();
    }
}
