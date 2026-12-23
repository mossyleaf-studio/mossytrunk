<?php

declare(strict_types=1);

namespace App\Commission\Application\GenerateDocument;

use App\Commission\Domain\Commission;
use App\Commission\Domain\CommissionDocument;
use App\Commission\Domain\CommissionDocumentRepository;
use App\Commission\Domain\CommissionRepository;
use App\Commission\Domain\DocumentKind;
use App\Commission\Domain\IssuedNumber;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class GenerateDocumentHandler
{
    public function __construct(
        private CommissionRepository $commissions,
        private CommissionDocumentRepository $documents,
        private DocumentIssuer $issuer,
        private CommissionPdf $pdf,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $commissionId, DocumentKind $kind, ?\DateTimeImmutable $day = null): void
    {
        $commission = $this->commissions->get(Ulid::fromString($commissionId));
        $issued = $this->issuer->issue($commission, $kind, $this->pdf->settingsFor($commission, $kind), $day);
        $this->store($commission, $kind, $this->pdf->render($commission, $kind, $issued), $issued);
        $this->transaction->saveChanges();
    }

    private function store(Commission $commission, DocumentKind $kind, string $pdf, IssuedNumber $issued): void
    {
        $quote = DocumentKind::Quote === $kind ? $this->documents->find($commission->id(), $kind) : null;
        if (null === $quote) {
            $this->documents->add(CommissionDocument::generate($commission, $kind, $pdf, $issued));

            return;
        }

        $quote->regenerate($pdf, $issued);
    }
}
