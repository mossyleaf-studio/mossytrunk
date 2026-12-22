<?php

declare(strict_types=1);

namespace App\Tests\Unit\Commission\Infrastructure;

use App\Commission\Infrastructure\Document\PhpWordTemplates;
use App\Tests\Support\WordTemplateFiles;
use PhpOffice\PhpWord\Settings;
use PHPUnit\Framework\TestCase;

final class PhpWordTemplatesTest extends TestCase
{
    use WordTemplateFiles;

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
}
