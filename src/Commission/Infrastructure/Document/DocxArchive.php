<?php

declare(strict_types=1);

namespace App\Commission\Infrastructure\Document;

use App\Commission\Application\Exception\TemplateNotWord;
use App\Commission\Application\Exception\TemplateTooLarge;

final class DocxArchive
{
    private const int MAX_UNPACKED_BYTES = 30 * 1024 * 1024;
    private const int MAX_ENTRIES = 1000;

    /**
     * @return array<string, string>
     */
    public static function unpack(string $content): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($path, $content);
        $zip = new \ZipArchive();
        try {
            if (true !== $zip->open($path, \ZipArchive::RDONLY)) {
                throw new TemplateNotWord();
            }

            return self::entries($zip);
        } finally {
            unlink($path);
        }
    }

    /**
     * @return array<string, string>
     */
    private static function entries(\ZipArchive $zip): array
    {
        if ($zip->numFiles > self::MAX_ENTRIES) {
            throw new TemplateTooLarge();
        }
        $entries = [];
        $left = self::MAX_UNPACKED_BYTES;
        for ($index = 0; $index < $zip->numFiles; ++$index) {
            $name = (string) $zip->getNameIndex($index);
            $entries[$name] = self::read($zip, $index, $left);
            $left -= \strlen($entries[$name]);
        }
        $zip->close();

        return $entries;
    }

    private static function read(\ZipArchive $zip, int $index, int $limit): string
    {
        $stream = $zip->getStreamIndex($index);
        if (false === $stream) {
            throw new TemplateNotWord();
        }
        $data = stream_get_contents($stream, $limit + 1);
        fclose($stream);
        if (false === $data) {
            throw new TemplateNotWord();
        }
        if (\strlen($data) > $limit) {
            throw new TemplateTooLarge();
        }

        return $data;
    }
}
