<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\Crypto;

use App\Identity\Application\Workspace\SecretCipher;
use App\Identity\Domain\SecretName;
use App\Identity\Domain\Workspace;
use App\Planning\Application\MossyDew\TokenVault;
use App\Planning\Domain\MossyDewLink;
use Symfony\Component\Uid\Ulid;

final readonly class SecretTokenVault implements TokenVault
{
    public function __construct(private SecretCipher $cipher)
    {
    }

    public function seal(string $token, Workspace $workspace, Ulid $userId): string
    {
        return $this->cipher->encrypt($token, $workspace, $this->name($userId));
    }

    public function open(MossyDewLink $link): string
    {
        return $this->cipher->decrypt($link->token(), $link->workspace(), $this->name($link->userId()));
    }

    private function name(Ulid $userId): SecretName
    {
        return SecretName::of('mossydew', strtolower((string) $userId));
    }
}
