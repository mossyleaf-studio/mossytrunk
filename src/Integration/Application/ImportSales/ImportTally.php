<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

final readonly class ImportTally
{
    /**
     * @param array<string, true> $createdProducts
     */
    public function __construct(
        public array $createdProducts = [],
        public int $categoriesCreated = 0,
        public int $linksDropped = 0,
    ) {
    }
}
