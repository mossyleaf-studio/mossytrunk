<?php

declare(strict_types=1);

namespace App\Integration\Application;

final readonly class StockedCategory
{
    public function __construct(
        public string $id,
        public string $name,
    ) {
    }
}
