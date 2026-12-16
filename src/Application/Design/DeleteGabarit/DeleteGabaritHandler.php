<?php

declare(strict_types=1);

namespace App\Application\Design\DeleteGabarit;

use App\Application\Transaction;
use App\Domain\Design\DesignRepository;
use App\Domain\Design\Exception\GabaritInUse;
use App\Domain\Design\GabaritRepository;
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
        $this->transaction->commit();
    }
}
