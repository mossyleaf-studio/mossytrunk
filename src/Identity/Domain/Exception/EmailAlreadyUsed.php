<?php

declare(strict_types=1);

namespace App\Identity\Domain\Exception;

final class EmailAlreadyUsed extends InvalidAccount
{
    public function __construct(string $email)
    {
        parent::__construct('identity.email_already_used', ['email' => $email]);
    }
}
