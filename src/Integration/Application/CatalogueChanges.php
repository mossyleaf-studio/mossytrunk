<?php

declare(strict_types=1);

namespace App\Integration\Application;

final readonly class CatalogueChanges
{
    public function __construct(
        public int $created,
        public int $updated,
        public int $retired,
    ) {
    }
}
