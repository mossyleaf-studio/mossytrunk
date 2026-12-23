<?php

declare(strict_types=1);

namespace App\Commission\Application\GenerateDocument;

use App\Commission\Application\Document\DocumentRenderer;
use App\Commission\Application\Exception\NoDocumentTemplate;
use App\Commission\Domain\Commission;
use App\Commission\Domain\DocumentKind;
use App\Commission\Domain\DocumentRequirements;
use App\Commission\Domain\DocumentSettings;
use App\Commission\Domain\DocumentSettingsRepository;
use App\Commission\Domain\DocumentTemplateRepository;
use App\Commission\Domain\IssuedNumber;
use App\Commission\Domain\SellerDetails;

final readonly class CommissionPdf
{
    public function __construct(
        private DocumentSettingsRepository $settings,
        private DocumentTemplateRepository $templates,
        private DocumentRenderer $renderer,
    ) {
    }

    public function settingsFor(Commission $commission, DocumentKind $kind): DocumentSettings
    {
        $settings = $this->settings->current();
        DocumentRequirements::check($kind, $settings?->seller() ?? new SellerDetails(), $commission->customer());
        \assert($settings instanceof DocumentSettings);

        return $settings;
    }

    public function render(Commission $commission, DocumentKind $kind, IssuedNumber $issued): string
    {
        $seller = $this->settingsFor($commission, $kind)->seller();
        $template = $this->templates->find($kind)?->content() ?? throw new NoDocumentTemplate($kind);

        return $this->renderer->pdf($template, CommissionData::of($commission, $kind, $seller, $issued));
    }
}
