<?php

declare(strict_types=1);

namespace App\Commission\Application\GenerateDocument;

use App\Commission\Application\Document\DocumentRenderer;
use App\Commission\Application\Exception\NoDocumentTemplate;
use App\Commission\Domain\Commission;
use App\Commission\Domain\CommissionDocument;
use App\Commission\Domain\CommissionDocumentRepository;
use App\Commission\Domain\CommissionRepository;
use App\Commission\Domain\DocumentKind;
use App\Commission\Domain\DocumentRequirements;
use App\Commission\Domain\DocumentSettings;
use App\Commission\Domain\DocumentSettingsRepository;
use App\Commission\Domain\DocumentTemplateRepository;
use App\Commission\Domain\IssuedNumber;
use App\Commission\Domain\SellerDetails;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class GenerateDocumentHandler
{
    public function __construct(
        private CommissionRepository $commissions,
        private CommissionDocumentRepository $documents,
        private DocumentSettingsRepository $settings,
        private DocumentTemplateRepository $templates,
        private DocumentIssuer $issuer,
        private DocumentRenderer $renderer,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $commissionId, DocumentKind $kind, ?\DateTimeImmutable $day = null): void
    {
        $commission = $this->commissions->get(Ulid::fromString($commissionId));
        $settings = $this->settings->current();
        DocumentRequirements::check($kind, $settings?->seller() ?? new SellerDetails(), $commission->customer());
        $template = $this->templates->find($kind)?->content() ?? throw new NoDocumentTemplate($kind);
        \assert($settings instanceof DocumentSettings);
        $issued = $this->issuer->issue($commission, $kind, $settings, $day);
        $this->store($commission, $kind, $this->renderer->pdf($template, CommissionData::of($commission, $kind, $settings->seller(), $issued)), $issued);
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
