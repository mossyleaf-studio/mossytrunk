<?php

declare(strict_types=1);

namespace App\Commission\Application\Document;

interface TemplateInspector
{
    public function assertSafe(string $template): void;

    /**
     * @return list<string>
     */
    public function missingFonts(string $template): array;
}
