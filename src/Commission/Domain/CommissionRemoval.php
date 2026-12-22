<?php

declare(strict_types=1);

namespace App\Commission\Domain;

use App\Commission\Domain\Exception\InvoicedCommissionNotDeletable;
use App\Commission\Domain\Exception\PaidCommissionNotDeletable;

final readonly class CommissionRemoval
{
    public function __construct(
        private CommissionRepository $commissions,
        private CommissionDocumentRepository $documents,
    ) {
    }

    public function remove(Commission $commission): void
    {
        if ($commission->isPaid()) {
            throw new PaidCommissionNotDeletable();
        }
        if ([] !== $this->documents->issuedInvoices($commission->id())) {
            throw new InvoicedCommissionNotDeletable();
        }

        $this->commissions->remove($commission);
    }
}
