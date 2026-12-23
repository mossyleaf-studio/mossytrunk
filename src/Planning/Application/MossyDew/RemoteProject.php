<?php

declare(strict_types=1);

namespace App\Planning\Application\MossyDew;

final readonly class RemoteProject
{
    public function __construct(
        public string $id,
        public string $name,
        public string $color,
    ) {
    }
}
