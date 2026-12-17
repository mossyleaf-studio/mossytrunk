<?php

declare(strict_types=1);

namespace App\Identity\Application\Workspace;

use App\Identity\Domain\SecretName;
use App\Identity\Domain\Workspace;

interface SecretCipher
{
    public function encrypt(string $plaintext, Workspace $workspace, SecretName $name): string;

    public function decrypt(string $ciphertext, Workspace $workspace, SecretName $name): string;
}
