<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration\Presentation\Api;

use App\Integration\Presentation\Api\ImportCatalogueController;
use PHPUnit\Framework\TestCase;

final class CatalogueUploadLimitTest extends TestCase
{
    public function testPhpLetsThroughEveryFileTheImportAcceptsAndKeepsItsWarningsOutOfTheAnswer(): void
    {
        $settings = parse_ini_file(__DIR__.'/../../../../../docker/php/app.ini', scanner_mode: \INI_SCANNER_RAW);
        self::assertIsArray($settings);
        $upload = $settings['upload_max_filesize'] ?? null;
        $post = $settings['post_max_size'] ?? null;
        self::assertIsString($upload);
        self::assertIsString($post);

        self::assertGreaterThanOrEqual(ImportCatalogueController::MAX_BYTES, ini_parse_quantity($upload));
        self::assertGreaterThan(ini_parse_quantity($upload), ini_parse_quantity($post));
        self::assertSame('Off', $settings['display_startup_errors'] ?? null);
    }
}
