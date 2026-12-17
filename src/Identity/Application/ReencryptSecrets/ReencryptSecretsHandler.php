<?php

declare(strict_types=1);

namespace App\Identity\Application\ReencryptSecrets;

use App\Identity\Application\Workspace\SecretCipher;
use App\Identity\Domain\WorkspaceSecretRepository;
use Psr\Clock\ClockInterface;

final readonly class ReencryptSecretsHandler
{
    public function __construct(
        private WorkspaceSecretRepository $secrets,
        private SecretCipher $cipher,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(): int
    {
        $legacy = $this->secrets->legacy();
        foreach ($legacy as $secret) {
            $workspace = $secret->workspace();
            $name = $secret->name();
            $secret->replace($this->cipher->encrypt($this->cipher->decrypt($secret->ciphertext(), $workspace, $name), $workspace, $name), $this->clock->now());
        }

        return \count($legacy);
    }
}
