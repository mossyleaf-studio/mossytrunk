<?php

declare(strict_types=1);

namespace App\Commission\Application\PreviewTemplate;

final readonly class TemplatePreview
{
    /**
     * @param list<string> $missingFonts
     */
    public function __construct(
        public string $pdf,
        public array $missingFonts,
    ) {
    }
}
