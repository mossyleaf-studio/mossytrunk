<?php

declare(strict_types=1);

namespace App\Application\Planning\PlanDesignRelease;

use App\Application\Planning\TargetEvent;
use App\Application\Transaction;
use App\Domain\Design\DesignRepository;
use App\Domain\Planning\Exception\ReleaseAlreadyPlanned;
use App\Domain\Planning\Release;
use App\Domain\Planning\ReleaseRepository;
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
        $this->transaction->commit();

        return $release->id();
    }
}
