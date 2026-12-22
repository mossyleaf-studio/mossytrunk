<?php

declare(strict_types=1);

namespace App\Commission\Application\GetDocumentSettings;

use App\Commission\Domain\DocumentKind;
use App\Commission\Domain\DocumentSettingsRepository;
use App\Commission\Domain\DocumentTemplateRepository;
use App\Commission\Domain\SellerDetails;

final readonly class GetDocumentSettingsHandler
{
    public function __construct(
        private DocumentSettingsRepository $settings,
        private DocumentTemplateRepository $templates,
    ) {
    }

    public function __invoke(): DocumentSettingsView
    {
        $settings = $this->settings->current();
        $seller = $settings?->seller() ?? new SellerDetails();

        return new DocumentSettingsView(
            $seller->name() ?? '',
            $seller->address() ?? '',
            $seller->siret() ?? '',
            $seller->vatMention() ?? '',
            $seller->paymentTerms() ?? '',
            $seller->paymentDays(),
            $seller->latePenaltyRate() ?? '',
            $settings?->firstInvoiceNumber() ?? 1,
            $settings?->hasIssuedInvoice() ?? false,
            [
                'quote' => null !== $this->templates->find(DocumentKind::Quote),
                'invoice' => null !== $this->templates->find(DocumentKind::Invoice),
            ],
        );
    }
}
