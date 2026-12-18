<?php

declare(strict_types=1);

namespace App\Planning\Application\PlanCollectionRelease;

use App\Design\Domain\DesignCollectionRepository;
use App\Planning\Application\TargetEvent;
use App\Planning\Domain\Exception\ReleaseAlreadyPlanned;
use App\Planning\Domain\Release;
use App\Planning\Domain\ReleaseRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class PlanCollectionReleaseHandler
{
    public function __construct(
        private ReleaseRepository $releases,
        private DesignCollectionRepository $collections,
        private TargetEvent $targetEvent,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(PlanCollectionRelease $command): Ulid
    {
        $collection = $this->collections->get(Ulid::fromString($command->collectionId));
        if (null !== $this->releases->ofCollection($collection->id())) {
            throw new ReleaseAlreadyPlanned($collection->name());
        }

        $release = Release::ofCollection($collection->workspace(), $collection->id(), $command->day, $this->targetEvent->of($command->eventId)?->id(), $command->steps);
        $this->releases->add($release);
        $this->transaction->saveChanges();

        return $release->id();
    }
}
