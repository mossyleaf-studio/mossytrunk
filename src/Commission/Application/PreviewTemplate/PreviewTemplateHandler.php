<?php

declare(strict_types=1);

namespace App\Commission\Application\PreviewTemplate;

use App\Commission\Application\Document\DocumentRenderer;
use App\Commission\Application\Document\SampleDocument;
use App\Commission\Application\Document\TemplateInspector;
use App\Commission\Application\Exception\NoDocumentTemplate;
use App\Commission\Domain\DocumentKind;
use App\Commission\Domain\DocumentTemplateRepository;

final readonly class PreviewTemplateHandler
{
    public function __construct(
        private DocumentTemplateRepository $templates,
        private TemplateInspector $inspector,
        private DocumentRenderer $renderer,
        private SampleDocument $sample,
    ) {
    }

    public function __invoke(DocumentKind $kind): TemplatePreview
    {
        $content = $this->templates->find($kind)?->content() ?? throw new NoDocumentTemplate($kind);

        return new TemplatePreview(base64_encode($this->renderer->pdf($content, $this->sample->of($kind))), $this->inspector->missingFonts($content));
    }
}
