<?php

declare(strict_types=1);

namespace App\Commission\Infrastructure\Document;

use PhpOffice\PhpWord\Exception\Exception;
use PhpOffice\PhpWord\TemplateProcessor;

final class DisposableTemplate extends TemplateProcessor
{
    private const string BLANK = "\u{E000}";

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

    /**
     * @param list<array<string, string>> $lines
     */
    public function repeatRow(string $anchor, array $lines): void
    {
        $this->cloneRowAndSetValues($anchor, array_map(static fn (array $line): array => array_map(static fn (string $value): string => '' === $value ? self::BLANK : $value, $line), $lines));
        $withoutBlankParagraphs = preg_replace_callback(
            '#(?<=</w:p>)<w:p[ >](?:(?!</w:p>).)*</w:p>#s',
            static fn (array $paragraph): string => self::BLANK === strip_tags($paragraph[0]) ? '' : $paragraph[0],
            $this->tempDocumentMainPart,
        );
        $this->tempDocumentMainPart = str_replace(self::BLANK, '', (string) $withoutBlankParagraphs);
    }

    /**
     * @param array<string, string> $values
     */
    public function fillValues(array $values): void
    {
        $lines = array_filter(array_map(static fn (string $value): array => explode("\n", $value), $values), static fn (array $lines): bool => \count($lines) > 1);
        $counts = array_map(\count(...), $lines);
        $this->tempDocumentMainPart = ColumnLines::spread($this->tempDocumentMainPart, $counts);
        $this->tempDocumentHeaders = array_map(static fn (string $part): string => ColumnLines::spread($part, $counts), $this->tempDocumentHeaders);
        $this->tempDocumentFooters = array_map(static fn (string $part): string => ColumnLines::spread($part, $counts), $this->tempDocumentFooters);
        foreach ($lines as $name => $texts) {
            foreach ($texts as $line => $text) {
                $this->setValue($name.'#'.$line, $text);
            }
        }
        $this->setValues($values);
    }

    public function dispose(): void
    {
        if (is_file($this->tempDocumentFilename)) {
            unlink($this->tempDocumentFilename);
        }
    }
}
