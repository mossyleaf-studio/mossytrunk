<?php

declare(strict_types=1);

namespace App\Identity\Domain\Exception;

final class InvalidEmail extends InvalidAccount
{
    public function __construct(string $email)
    {
        parent::__construct('identity.invalid_email', ['email' => $email]);
    }
}
