<?php

declare(strict_types=1);

namespace App\Commission\Application\RegenerateInvoice;

use App\Commission\Application\GenerateDocument\CommissionPdf;
use App\Commission\Application\GenerateDocument\DocumentIssuer;
use App\Commission\Domain\CommissionDocumentRepository;
use App\Commission\Domain\DocumentKind;
use App\Shared\Application\Transaction;
use App\Shared\Domain\Exception\NotFound;
use Symfony\Component\Uid\Ulid;

final readonly class RegenerateInvoiceHandler
{
    public function __construct(
        private CommissionDocumentRepository $documents,
        private DocumentIssuer $issuer,
        private CommissionPdf $pdf,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $commissionId, ?\DateTimeImmutable $day = null): void
    {
        $invoices = $this->documents->issuedInvoices(Ulid::fromString($commissionId));
        $latest = end($invoices) ?: throw new NotFound('commission_document', $commissionId);
        $issued = $this->issuer->reissue($latest, $day);
        $latest->reissue($this->pdf->render($latest->commission(), DocumentKind::Invoice, $issued), $issued);
        $this->transaction->saveChanges();
    }
}
