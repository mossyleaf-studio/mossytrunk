<?php

declare(strict_types=1);

namespace App\Design\Application\WithdrawDeclination;

use App\Design\Domain\DesignRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class WithdrawDeclinationHandler
{
    public function __construct(
        private DesignRepository $designs,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $designId, string $declinationId): void
    {
        $this->designs->get(Ulid::fromString($designId))->withdraw(Ulid::fromString($declinationId));
        $this->transaction->commit();
    }
}
