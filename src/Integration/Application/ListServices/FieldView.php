<?php

declare(strict_types=1);

namespace App\Integration\Application\ListServices;

final readonly class FieldView
{
    public function __construct(
        public string $name,
        public string $label,
        public bool $secret,
        public bool $required,
        public ?string $hint,
        public int $maxLength,
    ) {
    }
}
