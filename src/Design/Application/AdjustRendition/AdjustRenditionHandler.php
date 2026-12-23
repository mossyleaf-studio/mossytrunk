<?php

declare(strict_types=1);

namespace App\Design\Application\AdjustRendition;

use App\Design\Domain\DesignRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class AdjustRenditionHandler
{
    public function __construct(
        private DesignRepository $designs,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(AdjustRendition $command): void
    {
        $this->designs->get(Ulid::fromString($command->designId))->adjust(Ulid::fromString($command->renditionId), $command->productName, $command->formatPrices);
        $this->transaction->saveChanges();
    }
}
