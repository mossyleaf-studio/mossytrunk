<?php

declare(strict_types=1);

namespace App\Commission\Application\DownloadDocument;

final readonly class DocumentFile
{
    public function __construct(
        public string $commissionTitle,
        public string $content,
    ) {
    }
}
