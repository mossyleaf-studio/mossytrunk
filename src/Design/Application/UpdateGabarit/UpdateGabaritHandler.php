<?php

declare(strict_types=1);

namespace App\Design\Application\UpdateGabarit;

use App\Design\Application\GabaritAvailability;
use App\Design\Domain\Gabarit;
use App\Design\Domain\GabaritRepository;
use App\Product\Application\ProductTypeChoice;
use App\Shared\Application\Transaction;
use App\Shared\Domain\Money;
use Symfony\Component\Uid\Ulid;

final readonly class UpdateGabaritHandler
{
    public function __construct(
        private GabaritRepository $gabarits,
        private GabaritAvailability $availability,
        private ProductTypeChoice $types,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(UpdateGabarit $command): Gabarit
    {
        $type = $this->types->of($command->typeId);
        $gabarit = $this->gabarits->get(Ulid::fromString($command->gabaritId));
        $this->availability->assertNameFree($command->name, $gabarit);

        $gabarit->describe($command->name, $type, Money::cents($command->sellingPriceCents), $type->offerVariants($command->variants), $command->adaptations);
        $this->transaction->saveChanges();

        return $gabarit;
    }
}
