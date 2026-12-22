<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\Workspace\SecretCipher;
use App\Identity\Application\Workspace\WorkspaceSecrets;
use App\Identity\Domain\Exception\EmptySecret;
use App\Identity\Domain\SecretName;
use App\Identity\Domain\WorkspaceSecretRepository;
use App\Shared\Application\Reloading;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class WorkspaceSecretsTest extends TestCase
{
    public function testABlankSecretIsNotKept(): void
    {
        $secrets = new WorkspaceSecrets(self::createStub(WorkspaceSecretRepository::class), self::createStub(SecretCipher::class), new MockClock(), self::createStub(Reloading::class));

        $this->expectException(EmptySecret::class);

        $secrets->keep(TestWorkspace::get(), SecretName::of('etsy', 'token'), '  ');
    }
}
