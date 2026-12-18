<?php

declare(strict_types=1);

namespace App\Design\Application\CreateGabarit;

use App\Design\Application\GabaritAvailability;
use App\Design\Domain\Gabarit;
use App\Design\Domain\GabaritRepository;
use App\Product\Application\ProductTypeChoice;
use App\Shared\Application\Transaction;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\Money;

final readonly class CreateGabaritHandler
{
    public function __construct(
        private GabaritRepository $gabarits,
        private GabaritAvailability $availability,
        private ProductTypeChoice $types,
        private WorkspaceContext $workspace,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(CreateGabarit $command): Gabarit
    {
        $type = $this->types->of($command->typeId);
        $this->availability->assertNameFree($command->name);

        $gabarit = Gabarit::create($this->workspace->current(), $command->name, $type, Money::cents($command->sellingPriceCents), $type->offerVariants($command->variants), $command->adaptations);
        $this->gabarits->add($gabarit);
        $this->transaction->saveChanges();

        return $gabarit;
    }
}
