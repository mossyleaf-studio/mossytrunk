<?php

declare(strict_types=1);

namespace App\Commission\Application\Document;

interface PdfConverter
{
    public function convert(string $word): string;
}
