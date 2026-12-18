<?php

declare(strict_types=1);

namespace App\Planning\Application\ReplanRelease;

use App\Planning\Application\TargetEvent;
use App\Planning\Domain\ReleaseRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class ReplanReleaseHandler
{
    public function __construct(
        private ReleaseRepository $releases,
        private TargetEvent $targetEvent,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(ReplanRelease $command): void
    {
        $release = $this->releases->get(Ulid::fromString($command->releaseId));
        $release->schedule($command->day, $this->targetEvent->of($command->eventId)?->id());
        $release->replan($command->steps);
        $this->transaction->saveChanges();
    }
}
