<?php

declare(strict_types=1);

namespace App\Design\Application\DeleteGabarit;

use App\Design\Domain\DesignRepository;
use App\Design\Domain\Exception\GabaritInUse;
use App\Design\Domain\GabaritRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class DeleteGabaritHandler
{
    public function __construct(
        private GabaritRepository $gabarits,
        private DesignRepository $designs,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $gabaritId): void
    {
        $gabarit = $this->gabarits->get(Ulid::fromString($gabaritId));

        $declined = $this->designs->countDeclinedOn($gabarit);
        if ($declined > 0) {
            throw new GabaritInUse($gabarit->name(), $declined);
        }

        $this->gabarits->remove($gabarit);
        $this->transaction->saveChanges();
    }
}
