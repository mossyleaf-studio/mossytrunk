<?php

declare(strict_types=1);

namespace App\Identity\Application\Workspace;

use App\Identity\Domain\Exception\EmptySecret;
use App\Identity\Domain\SecretName;
use App\Identity\Domain\Workspace;
use App\Identity\Domain\WorkspaceSecret;
use App\Identity\Domain\WorkspaceSecretRepository;
use App\Shared\Application\Reloading;
use Psr\Clock\ClockInterface;

final readonly class WorkspaceSecrets
{
    public function __construct(
        private WorkspaceSecretRepository $secrets,
        private SecretCipher $cipher,
        private ClockInterface $clock,
        private Reloading $reloading,
    ) {
    }

    public function reveal(Workspace $workspace, SecretName $name): ?string
    {
        $secret = $this->secrets->find($workspace, $name);

        return null === $secret ? null : $this->cipher->decrypt($secret->ciphertext(), $workspace, $name);
    }

    public function reload(Workspace $workspace, SecretName $name): void
    {
        $secret = $this->secrets->find($workspace, $name);
        if (null !== $secret) {
            $this->reloading->reload($secret);
        }
    }

    public function keep(Workspace $workspace, SecretName $name, string $plaintext): void
    {
        $plaintext = trim($plaintext);
        if ('' === $plaintext) {
            throw new EmptySecret();
        }

        $ciphertext = $this->cipher->encrypt($plaintext, $workspace, $name);
        $secret = $this->secrets->find($workspace, $name);
        if (null === $secret) {
            $this->secrets->add(WorkspaceSecret::store($workspace, $name, $ciphertext, $this->clock->now()));
        } else {
            $secret->replace($ciphertext, $this->clock->now());
        }
    }

    public function forget(Workspace $workspace, SecretName $name): void
    {
        $secret = $this->secrets->find($workspace, $name);
        if (null !== $secret) {
            $this->secrets->remove($secret);
        }
    }
}
