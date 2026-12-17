<?php

declare(strict_types=1);

namespace App\Identity\Application\SignIn;

final readonly class SignIn
{
    public function __construct(
        public string $accountId,
        public ?string $email,
        public ?string $name = null,
        public ?string $workspace = null,
        public bool $emailVerified = false,
    ) {
    }
}
