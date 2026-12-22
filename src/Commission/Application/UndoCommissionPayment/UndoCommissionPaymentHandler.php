<?php

declare(strict_types=1);

namespace App\Commission\Application\UndoCommissionPayment;

use App\Commission\Domain\Commission;
use App\Commission\Domain\CommissionRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class UndoCommissionPaymentHandler
{
    public function __construct(
        private CommissionRepository $commissions,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $commissionId): Commission
    {
        $commission = $this->commissions->get(Ulid::fromString($commissionId));
        $commission->undoPayment();
        $this->transaction->saveChanges();

        return $commission;
    }
}
