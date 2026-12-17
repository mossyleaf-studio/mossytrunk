<?php

declare(strict_types=1);

namespace App\Stock\Domain;

final readonly class Narrowing
{
    public function __construct(
        public int $stillExplained,
        public int $released,
    ) {
    }
}
