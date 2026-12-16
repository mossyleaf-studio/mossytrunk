<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security\Accounts;

use App\Identity\Application\SignIn\SignIn;

final readonly class AccountsSignIn
{
    public function __construct(
        public SignIn $command,
        public ?string $idToken,
    ) {
    }
}
