<?php

declare(strict_types=1);

namespace App\Integration\Application\ExportCatalogue;

final readonly class CatalogueFile
{
    public function __construct(
        public string $filename,
        public string $content,
        public int $itemCount,
    ) {
    }
}
