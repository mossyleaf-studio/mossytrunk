<?php

declare(strict_types=1);

namespace App\Application\Planning\PlanCollectionRelease;

use App\Application\Planning\TargetEvent;
use App\Application\Transaction;
use App\Domain\Design\DesignCollectionRepository;
use App\Domain\Planning\Exception\ReleaseAlreadyPlanned;
use App\Domain\Planning\Release;
use App\Domain\Planning\ReleaseRepository;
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
        $this->transaction->commit();

        return $release->id();
    }
}
