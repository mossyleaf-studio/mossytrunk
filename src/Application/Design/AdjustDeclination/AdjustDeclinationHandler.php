<?php

declare(strict_types=1);

namespace App\Application\Design\AdjustDeclination;

use App\Application\Transaction;
use App\Domain\Design\DesignRepository;
use App\Domain\Shared\Money;
use Symfony\Component\Uid\Ulid;

final readonly class AdjustDeclinationHandler
{
    public function __construct(
        private DesignRepository $designs,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(AdjustDeclination $command): void
    {
        $design = $this->designs->get(Ulid::fromString($command->designId));
        $declinationId = Ulid::fromString($command->declinationId);
        $variants = $design->declination($declinationId)->gabarit()->type()->offerVariants($command->variants);
        $design->adjust($declinationId, $command->productName, Money::cents($command->sellingPriceCents), $variants);
        $this->transaction->commit();
    }
}
