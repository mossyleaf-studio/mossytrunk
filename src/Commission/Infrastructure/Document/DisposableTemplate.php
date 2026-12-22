<?php

declare(strict_types=1);

namespace App\Commission\Infrastructure\Document;

use PhpOffice\PhpWord\Exception\Exception;
use PhpOffice\PhpWord\TemplateProcessor;

final class DisposableTemplate extends TemplateProcessor
{
    public function cloneRow($search, $numberOfClones): void
    {
        $position = strpos($this->tempDocumentMainPart, static::ensureMacroCompleted($search));
        if (false !== $position && str_contains($this->getSlice($this->findRowStart($position), $position), '</w:tr>')) {
            throw new Exception('The template variable is not in a table row.');
        }
        parent::cloneRow($search, $numberOfClones);
    }

    protected function findRowStart($offset): int
    {
        $fromEnd = $offset - strlen($this->tempDocumentMainPart);
        $starts = array_filter([
            strrpos($this->tempDocumentMainPart, '<w:tr ', $fromEnd),
            strrpos($this->tempDocumentMainPart, '<w:tr>', $fromEnd),
        ], is_int(...));
        if ([] === $starts) {
            throw new Exception('Can not find the start position of the row to clone.');
        }

        return max($starts);
    }

    public function dispose(): void
    {
        if (is_file($this->tempDocumentFilename)) {
            unlink($this->tempDocumentFilename);
        }
    }
}
