<?php

declare(strict_types=1);

namespace App\Design\Application\CreateDesign;

use App\Design\Domain\Design;
use App\Design\Domain\DesignCollectionRepository;
use App\Design\Domain\DesignRepository;
use App\Design\Domain\FormatRepository;
use App\Shared\Application\Transaction;
use App\Shared\Application\WorkspaceContext;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class CreateDesignHandler
{
    public function __construct(
        private DesignRepository $designs,
        private DesignCollectionRepository $collections,
        private FormatRepository $formats,
        private WorkspaceContext $workspace,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(CreateDesign $command): Ulid
    {
        $collection = null === $command->collectionId ? null : $this->collections->get(Ulid::fromString($command->collectionId));

        $design = Design::start($this->workspace->current(), $command->name, $this->clock->now(), $collection, $command->notes);
        foreach ($command->variants as $variant) {
            $design->declareVariants($design->variants()->with($variant));
        }
        foreach ($command->formatIds as $formatId) {
            $design->decline($this->formats->get(Ulid::fromString($formatId)), $this->clock->now());
        }
        $this->designs->add($design);
        $this->transaction->saveChanges();

        return $design->id();
    }
}
