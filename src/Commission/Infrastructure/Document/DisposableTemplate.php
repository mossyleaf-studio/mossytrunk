<?php

declare(strict_types=1);

namespace App\Commission\Infrastructure\Document;

use PhpOffice\PhpWord\TemplateProcessor;

final class DisposableTemplate extends TemplateProcessor
{
    public function dispose(): void
    {
        if (is_file($this->tempDocumentFilename)) {
            unlink($this->tempDocumentFilename);
        }
    }
}
