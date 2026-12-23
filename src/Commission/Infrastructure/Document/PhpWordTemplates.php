<?php

declare(strict_types=1);

namespace App\Commission\Infrastructure\Document;

use App\Commission\Application\Document\Placeholders;
use App\Commission\Application\Document\WordTemplates;
use App\Commission\Application\Exception\TemplateLinesOutsideTable;
use App\Commission\Application\Exception\TemplateNotWord;
use PhpOffice\PhpWord\Exception\Exception as PhpWordException;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\TemplateProcessor;

final class PhpWordTemplates implements WordTemplates
{
    public function variables(string $template): array
    {
        return $this->withProcessor($template, static fn (TemplateProcessor $processor): array => array_values(array_map(strval(...), $processor->getVariables())));
    }

    public function fill(string $template, array $values, array $lines): string
    {
        return $this->withProcessor($template, static function (TemplateProcessor $processor) use ($values, $lines): string {
            if (\in_array(Placeholders::LINE_ANCHOR, $processor->getVariables(), true)) {
                self::repeatLineRow($processor, $lines);
            }
            foreach ($values as $name => $value) {
                $processor->setValue($name, $value);
            }

            return (string) file_get_contents($processor->save());
        });
    }

    /**
     * @param list<array<string, string>> $lines
     */
    private static function repeatLineRow(TemplateProcessor $processor, array $lines): void
    {
        try {
            $processor->cloneRowAndSetValues(Placeholders::LINE_ANCHOR, $lines);
        } catch (PhpWordException) {
            throw new TemplateLinesOutsideTable();
        }
    }

    /**
     * @template T
     *
     * @param \Closure(TemplateProcessor): T $use
     *
     * @return T
     */
    private function withProcessor(string $template, \Closure $use): mixed
    {
        Settings::setOutputEscapingEnabled(true);
        $path = (string) tempnam(sys_get_temp_dir(), 'template');
        try {
            file_put_contents($path, $template);
            try {
                $processor = new DisposableTemplate($path);
            } catch (\Throwable) {
                throw new TemplateNotWord();
            }
            try {
                return $use($processor);
            } finally {
                $processor->dispose();
            }
        } finally {
            unlink($path);
        }
    }
}
