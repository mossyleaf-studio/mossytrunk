<?php

declare(strict_types=1);

namespace App\Planning\Application\PlanDesignRelease;

use App\Design\Domain\DesignRepository;
use App\Planning\Application\TargetEvent;
use App\Planning\Domain\Exception\ReleaseAlreadyPlanned;
use App\Planning\Domain\Release;
use App\Planning\Domain\ReleaseRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class PlanDesignReleaseHandler
{
    public function __construct(
        private ReleaseRepository $releases,
        private DesignRepository $designs,
        private TargetEvent $targetEvent,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(PlanDesignRelease $command): Ulid
    {
        $design = $this->designs->get(Ulid::fromString($command->designId));
        if (null !== $this->releases->ofDesign($design->id())) {
            throw new ReleaseAlreadyPlanned($design->name());
        }

        $release = Release::ofDesign($design->workspace(), $design->id(), $command->day, $this->targetEvent->of($command->eventId)?->id(), $command->steps);
        $this->releases->add($release);
        $this->transaction->saveChanges();

        return $release->id();
    }
}
