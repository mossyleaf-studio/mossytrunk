<?php

declare(strict_types=1);

namespace App\Design\Application\CreateDesign;

use App\Design\Domain\Design;
use App\Design\Domain\DesignCollectionRepository;
use App\Design\Domain\DesignRepository;
use App\Design\Domain\GabaritRepository;
use App\Shared\Application\Transaction;
use App\Shared\Application\WorkspaceContext;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class CreateDesignHandler
{
    public function __construct(
        private DesignRepository $designs,
        private DesignCollectionRepository $collections,
        private GabaritRepository $gabarits,
        private WorkspaceContext $workspace,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(CreateDesign $command): Ulid
    {
        $collection = null === $command->collectionId ? null : $this->collections->get(Ulid::fromString($command->collectionId));

        $design = Design::start($this->workspace->current(), $command->name, $this->clock->now(), $collection, $command->notes);
        foreach ($command->gabaritIds as $gabaritId) {
            $design->decline($this->gabarits->get(Ulid::fromString($gabaritId)), $this->clock->now());
        }
        $this->designs->add($design);
        $this->transaction->saveChanges();

        return $design->id();
    }
}
