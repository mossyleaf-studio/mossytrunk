<?php

declare(strict_types=1);

namespace App\Tests\Unit\Commission\Infrastructure;

use App\Commission\Application\Exception\TemplateLinesOutsideTable;
use App\Commission\Infrastructure\Document\DocxArchive;
use App\Commission\Infrastructure\Document\PhpWordTemplates;
use App\Tests\Support\WordTemplateFiles;
use PhpOffice\PhpWord\Settings;
use PHPUnit\Framework\Attributes\TestWith;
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

    #[TestWith(['${customer.address}<w:tab/>mail@example.test', "1 rue <A>\tmail@example.test\n59000 Lille\nFrance"])]
    #[TestWith(['${customer.address}<w:tab/>${customer.identifiers}', "1 rue <A>\tSIRET\n59000 Lille\tTVA\nFrance"])]
    #[TestWith(['Roux<w:tab/>${customer.identifiers}', "Roux\tSIRET\n\tTVA"])]
    #[TestWith(['${customer.address} ${customer.identifiers}<w:tab/>mail', "1 rue <A> SIRET\tmail\n59000 Lille\nFrance\nTVA"])]
    #[TestWith(['${customer.address}', "1 rue <A>\n59000 Lille\nFrance"])]
    public function testTheLinesOfAValueStayInTheirColumn(string $line, string $expected): void
    {
        $run = '<w:r><w:rPr><w:b/></w:rPr><w:t>'.str_replace('<w:tab/>', '</w:t><w:tab/><w:t>', $line).'</w:t></w:r>';
        $template = self::documentOf('<w:p><w:pPr><w:tabs><w:tab w:val="left" w:pos="5103"/></w:tabs></w:pPr>'.$run.'</w:p>');

        $xml = self::documentXml((new PhpWordTemplates())->fill($template, ['customer.address' => "1 rue <A>\n59000 Lille\nFrance", 'customer.identifiers' => "SIRET\nTVA"], []));

        $body = strstr($xml, '<w:body>');
        self::assertIsString($body);
        self::assertSame($expected, html_entity_decode(strip_tags(str_replace(['<w:tab/>', '<w:br/>'], ["\t", "\n"], $body)), \ENT_XML1));
        self::assertSame(substr_count($body, '<w:r>'), substr_count($body, '<w:rPr><w:b/></w:rPr>'));
    }

    public function testThreeColumnsAreSpreadInTheBodyTheHeaderAndTheFooter(): void
    {
        $run = static fn (string $style, string $content): string => '<w:r><w:rPr>'.$style.'</w:rPr>'.$content.'</w:r>';
        $text = static fn (string $value): string => '<w:t xml:space="preserve">'.$value.'</w:t>';
        $line = static fn (string $address, string $name, string $terms): string => $run("\n<w:b/>", $text($address).'<w:tab/>').$run('<w:i/>', $text($name).'<w:tab/>').$run('<w:u/>', $text($terms));
        $paragraph = '<w:p>'.$line('${customer.address}', '${customer.name}', '${seller.paymentTerms}').'</w:p>';
        $part = static fn (string $tag): string => '<w:'.$tag.' xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'.$paragraph.'</w:'.$tag.'>';
        $template = self::templateWith(['word/document.xml' => $part('document'), 'word/header1.xml' => $part('hdr'), 'word/footer1.xml' => $part('ftr')]);

        $filled = (new PhpWordTemplates())->fill($template, ['customer.address' => "A1\nA2", 'customer.name' => 'N', 'seller.paymentTerms' => "T1\nT2\nT3"], []);

        $expected = '<w:p>'.$line('A1', 'N', 'T1')
            .$run("\n<w:b/>", '<w:br/>'.$text('A2')).$run('<w:u/>', '<w:tab/><w:tab/>'.$text('T2'))
            .$run('<w:u/>', '<w:br/><w:tab/><w:tab/>'.$text('T3')).'</w:p>';
        foreach (['word/document.xml', 'word/header1.xml', 'word/footer1.xml'] as $name) {
            self::assertStringContainsString($expected, DocxArchive::unpack($filled)[$name], $name);
        }
    }

    public function testAnAddedLineTakesTheStyleOfItsOwnTextOnly(): void
    {
        $template = self::documentOf('<w:p><w:r><w:rPr><w:b/></w:rPr><w:t>Client</w:t><w:tab/></w:r><w:r><w:t>${customer.identifiers}</w:t></w:r></w:p>');

        $xml = self::documentXml((new PhpWordTemplates())->fill($template, ['customer.identifiers' => "SIRET\nTVA"], []));

        self::assertStringContainsString('<w:r><w:br/><w:tab/><w:t xml:space="preserve">TVA</w:t></w:r></w:p>', $xml);
    }

    public function testALineWithoutDetailsLeavesNoBlankParagraphButKeepsItsCell(): void
    {
        $paragraph = static fn (string $text): string => '<w:p><w:r><w:t>'.$text.'</w:t></w:r></w:p>';
        $template = self::documentOf('<w:tbl><w:tr><w:tc>'.$paragraph('${line.name}').$paragraph('${line.details}').'</w:tc><w:tc>'.$paragraph('${line.details}').'</w:tc></w:tr></w:tbl>');

        $xml = self::documentXml((new PhpWordTemplates())->fill($template, [], [['line.name' => 'AAA', 'line.details' => ''], ['line.name' => 'BBB', 'line.details' => 'Mat']]));

        self::assertStringContainsString('<w:tr><w:tc>'.$paragraph('AAA').'</w:tc><w:tc>'.$paragraph('').'</w:tc></w:tr><w:tr><w:tc>'.$paragraph('BBB').$paragraph('Mat').'</w:tc><w:tc>'.$paragraph('Mat').'</w:tc></w:tr>', $xml);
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
