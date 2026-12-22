<?php

declare(strict_types=1);

namespace App\Tests\Unit\Commission\Infrastructure;

use App\Commission\Application\Exception\TemplateLinesOutsideTable;
use App\Commission\Infrastructure\Document\PhpWordTemplates;
use App\Tests\Support\WordTemplateFiles;
use PhpOffice\PhpWord\Settings;
use PHPUnit\Framework\TestCase;

final class PhpWordTemplatesTest extends TestCase
{
    use WordTemplateFiles;

    public function testTheLineRowIsRepeatedWhenOnlyTheHeaderRowHasAttributes(): void
    {
        $template = self::documentOf('<w:tbl><w:tr w:rsidR="00A1"><w:tc><w:p><w:r><w:t>Header</w:t></w:r></w:p></w:tc></w:tr><w:tr><w:tc><w:p><w:r><w:t>${line.name}</w:t></w:r></w:p></w:tc></w:tr></w:tbl>');

        $xml = self::documentXml((new PhpWordTemplates())->fill($template, [], [['line.name' => 'AAA'], ['line.name' => 'BBB']]));

        self::assertSame(1, substr_count($xml, 'Header'));
        self::assertSame(3, substr_count($xml, '</w:tr>'));
    }

    public function testALinePlaceholderAfterTheTableIsRefused(): void
    {
        $template = self::documentOf('<w:tbl><w:tr><w:tc><w:p/></w:tc></w:tr></w:tbl><w:p><w:r><w:t>${line.name}</w:t></w:r></w:p>');

        $this->expectException(TemplateLinesOutsideTable::class);

        (new PhpWordTemplates())->fill($template, [], [['line.name' => 'AAA']]);
    }

    public function testNoWorkingCopyOfATemplateIsLeftBehind(): void
    {
        $directory = sys_get_temp_dir().'/phpword-'.bin2hex(random_bytes(4));
        mkdir($directory);
        Settings::setTempDir($directory);
        $templates = new PhpWordTemplates();

        try {
            self::assertContains('line.name', $templates->variables(self::exampleTemplate()));
            self::assertStringStartsWith('PK', $templates->fill(self::exampleTemplate(), [], [['line.name' => 'Portrait']]));
            self::assertSame([], glob($directory.'/*'));
        } finally {
            Settings::setTempDir('');
            array_map(unlink(...), glob($directory.'/*') ?: []);
            rmdir($directory);
        }
    }

    private static function documentOf(string $body): string
    {
        $xml = (string) preg_replace_callback('#<w:body>.*</w:body>#s', static fn (): string => '<w:body>'.$body.'</w:body>', self::documentXml(self::exampleTemplate()));

        return self::templateWith(['word/document.xml' => $xml]);
    }

    private static function documentXml(string $word): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'filled');
        file_put_contents($path, $word);
        $zip = new \ZipArchive();
        $zip->open($path);
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        unlink($path);

        return $xml;
    }
}
