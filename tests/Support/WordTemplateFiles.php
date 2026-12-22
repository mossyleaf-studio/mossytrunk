<?php

declare(strict_types=1);

namespace App\Tests\Support;

trait WordTemplateFiles
{
    private static function exampleTemplate(string $locale = 'fr'): string
    {
        return (string) file_get_contents(\dirname(__DIR__, 2)."/src/Commission/Infrastructure/Document/example.$locale.docx");
    }

    /**
     * @param array<string, string> $entries
     */
    private static function templateWith(array $entries): string
    {
        return self::rewritten(static function (\ZipArchive $zip) use ($entries): void {
            foreach ($entries as $name => $data) {
                $zip->addFromString($name, $data);
            }
        });
    }

    private static function templateReplacing(string $search, string $replace, string $part = 'word/document.xml'): string
    {
        return self::rewritten(static function (\ZipArchive $zip) use ($search, $replace, $part): void {
            $zip->addFromString($part, str_replace($search, $replace, (string) $zip->getFromName($part)));
        });
    }

    private static function templateUnpackingTo(int $megabytes): string
    {
        $big = (string) tempnam(sys_get_temp_dir(), 'big');
        $stream = fopen($big, 'w');
        \assert(false !== $stream);
        for ($written = 0; $written < $megabytes; ++$written) {
            fwrite($stream, str_repeat('0', 1024 * 1024));
        }
        fclose($stream);
        try {
            return self::rewritten(static function (\ZipArchive $zip) use ($big): void {
                $zip->addFile($big, 'word/media/big.bin');
            });
        } finally {
            unlink($big);
        }
    }

    /**
     * @param \Closure(\ZipArchive): void $change
     */
    private static function rewritten(\Closure $change): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'template');
        file_put_contents($path, self::exampleTemplate());
        $zip = new \ZipArchive();
        $zip->open($path);
        $change($zip);
        $zip->close();
        $content = (string) file_get_contents($path);
        unlink($path);

        return $content;
    }
}
