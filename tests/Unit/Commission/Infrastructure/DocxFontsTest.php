<?php

declare(strict_types=1);

namespace App\Tests\Unit\Commission\Infrastructure;

use App\Commission\Infrastructure\Document\DocxFonts;
use App\Commission\Infrastructure\Document\ServerFonts;
use PHPUnit\Framework\TestCase;

final class DocxFontsTest extends TestCase
{
    public function testOnlyTheFontsNeitherInstalledNorEmbeddedAreMissing(): void
    {
        $entries = [
            'word/document.xml' => '<w:rFonts w:ascii="Calibri" w:hAnsi="Lobster"/><w:rFonts w:asciiTheme="majorHAnsi"/><w:rFonts w:ascii="Pacifico"/>',
            'word/theme/theme1.xml' => '<a:majorFont><a:latin typeface="Aptos Display"/></a:majorFont>',
            'word/fontTable.xml' => '<w:font w:name="Calibri"/><w:font w:name="Pacifico"><w:embedRegular r:id="rId1"/></w:font>',
        ];

        self::assertSame(['Lobster', 'Aptos Display'], (new ServerFonts())->missing(DocxFonts::used($entries), DocxFonts::embedded($entries)));
    }
}
