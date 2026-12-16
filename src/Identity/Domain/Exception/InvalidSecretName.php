<?php

declare(strict_types=1);

namespace App\Identity\Domain\Exception;

final class InvalidSecretName extends InvalidAccount
{
    public function __construct(string $name)
    {
        parent::__construct('identity.invalid_secret_name', ['name' => $name]);
    }
}
