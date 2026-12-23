<?php

declare(strict_types=1);

namespace App\Commission\Infrastructure\Document;

final class ColumnLines
{
    private const string PARAGRAPH = '#<w:p[ >](?:(?!<w:p[ >]|</w:p>).)*</w:p>#s';

    /**
     * @param array<string, int> $lineCounts
     */
    public static function spread(string $xml, array $lineCounts): string
    {
        return (string) preg_replace_callback(self::PARAGRAPH, static fn (array $paragraph): string => self::spreadParagraph($paragraph[0], $lineCounts), $xml);
    }

    /**
     * @param array<string, int> $lineCounts
     */
    private static function spreadParagraph(string $paragraph, array $lineCounts): string
    {
        $columns = explode('<w:tab/>', $paragraph);
        if (1 === \count($columns)) {
            return $paragraph;
        }
        $rows = [];
        foreach ($columns as $column => $content) {
            foreach (self::linesBelow($content, $lineCounts) as $row => [$name, $line]) {
                $rows[$row][$column] = [self::style($paragraph, $name), $name.'#'.$line];
            }
        }
        foreach (array_keys($lineCounts) as $name) {
            $paragraph = str_replace('${'.$name.'}', '${'.$name.'#0}', $paragraph);
        }

        return substr($paragraph, 0, -\strlen('</w:p>')).implode('', array_map(self::row(...), $rows)).'</w:p>';
    }

    /**
     * @param array<string, int> $lineCounts
     *
     * @return list<array{string, int}>
     */
    private static function linesBelow(string $content, array $lineCounts): array
    {
        preg_match_all('/\$\{([^}]+)\}/', $content, $macros);
        $lines = [];
        foreach ($macros[1] as $name) {
            for ($line = 1; $line < ($lineCounts[$name] ?? 1); ++$line) {
                $lines[] = [$name, $line];
            }
        }

        return $lines;
    }

    /**
     * @param array<int, array{string, string}> $cells
     */
    private static function row(array $cells): string
    {
        $row = '';
        $break = '<w:br/>';
        $reached = 0;
        foreach ($cells as $column => [$style, $macro]) {
            $row .= '<w:r>'.$style.$break.str_repeat('<w:tab/>', $column - $reached).'<w:t xml:space="preserve">${'.$macro.'}</w:t></w:r>';
            $break = '';
            $reached = $column;
        }

        return $row;
    }

    private static function style(string $paragraph, string $name): string
    {
        $before = (string) strstr($paragraph, '${'.$name.'}', true);

        return 1 === preg_match('#.*<w:r(?: [^>]*)?>(?!.*<w:r[ >])(<w:rPr>.*?</w:rPr>)#s', $before, $run) ? $run[1] : '';
    }
}
