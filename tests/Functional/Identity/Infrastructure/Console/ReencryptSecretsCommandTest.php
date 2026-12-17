<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity\Infrastructure\Console;

use App\Identity\Application\Workspace\WorkspaceSecrets;
use App\Identity\Domain\SecretName;
use App\Identity\Domain\Workspace;
use App\Identity\Domain\WorkspaceSecret;
use App\Identity\Infrastructure\Console\ReencryptSecretsCommand;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\TestMoment;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\BufferedOutput;

final class ReencryptSecretsCommandTest extends KernelTestCase
{
    use ActsAsUser;

    public function testRewritesTheLegacySecretsOfEveryWorkspaceAndOnlyOnce(): void
    {
        $first = self::actAsMemberOf('Atelier')->workspace();
        $second = self::createMember('Autre atelier')->workspace();
        $name = SecretName::of('sumup', 'api_key');
        $this->storeLegacy($first, $name, 'sup_sk_first');
        $this->storeLegacy($second, $name, 'sup_sk_second');
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->flush();

        $output = new BufferedOutput();
        self::assertSame(Command::SUCCESS, self::getContainer()->get(ReencryptSecretsCommand::class)($output));
        $entityManager->flush();
        $entityManager->clear();

        self::assertSame("2 secrets rewritten as v2.\n", $output->fetch());
        $secrets = self::getContainer()->get(WorkspaceSecrets::class);
        self::assertSame('sup_sk_first', $secrets->reveal($this->reload($first), $name));
        self::assertSame('sup_sk_second', $secrets->reveal($this->reload($second), $name));
        self::assertSame(2, $this->rows('v2:%'));
        self::assertSame(0, $this->rows('v1:%'));

        $again = new BufferedOutput();
        self::assertSame(Command::SUCCESS, self::getContainer()->get(ReencryptSecretsCommand::class)($again));
        self::assertSame("0 secrets rewritten as v2.\n", $again->fetch());
    }

    public function testKeepNeverStoresTheLegacyFormat(): void
    {
        $workspace = self::actAsMemberOf('Atelier')->workspace();
        $name = SecretName::of('sumup', 'api_key');
        $secrets = self::getContainer()->get(WorkspaceSecrets::class);

        $secrets->keep($workspace, $name, 'sup_sk_first');
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $secrets->keep($workspace, $name, 'sup_sk_second');
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        self::assertSame(1, $this->rows('v2:%'));
        self::assertSame(0, $this->rows('v1:%'));
    }

    private function storeLegacy(Workspace $workspace, SecretName $name, string $plaintext): void
    {
        $encoded = $_SERVER['APP_ENCRYPTION_KEY'];
        self::assertIsString($encoded);
        $key = base64_decode($encoded, true);
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $legacy = 'v1:'.base64_encode($nonce.sodium_crypto_secretbox($plaintext, $nonce, (string) $key));
        self::getContainer()->get(EntityManagerInterface::class)->persist(WorkspaceSecret::store($workspace, $name, $legacy, TestMoment::get()));
    }

    private function reload(Workspace $workspace): Workspace
    {
        $reloaded = self::getContainer()->get(EntityManagerInterface::class)->find(Workspace::class, $workspace->id());
        self::assertInstanceOf(Workspace::class, $reloaded);

        return $reloaded;
    }

    private function rows(string $like): int
    {
        $rows = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne('SELECT COUNT(*) FROM workspace_secret WHERE ciphertext LIKE ?', [$like]);
        self::assertIsInt($rows);

        return $rows;
    }
}
