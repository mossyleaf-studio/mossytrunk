<?php

declare(strict_types=1);

namespace App\Commission\Domain;

final readonly class IssuedNumber
{
    public function __construct(
        public int $number,
        public \DateTimeImmutable $on,
        public ?int $replaces = null,
    ) {
    }
}
