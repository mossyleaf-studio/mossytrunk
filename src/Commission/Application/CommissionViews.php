<?php

declare(strict_types=1);

namespace App\Commission\Application;

use App\Commission\Domain\Commission;
use App\Commission\Domain\CommissionDocumentRepository;
use App\Commission\Domain\DocumentKind;

final readonly class CommissionViews
{
    public function __construct(private CommissionDocumentRepository $documents)
    {
    }

    public function of(Commission $commission): CommissionView
    {
        return CommissionView::of(
            $commission,
            $this->documents->kindsOf($commission->id()),
            $this->documents->issuedInvoices($commission->id()),
            null !== $this->documents->find($commission->id(), DocumentKind::Quote)?->number(),
        );
    }
}
