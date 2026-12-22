<?php

declare(strict_types=1);

namespace App\Commission\Application\DeleteCommission;

use App\Commission\Domain\CommissionRemoval;
use App\Commission\Domain\CommissionRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class DeleteCommissionHandler
{
    public function __construct(
        private CommissionRepository $commissions,
        private CommissionRemoval $removal,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $commissionId): void
    {
        $this->removal->remove($this->commissions->get(Ulid::fromString($commissionId)));
        $this->transaction->saveChanges();
    }
}
