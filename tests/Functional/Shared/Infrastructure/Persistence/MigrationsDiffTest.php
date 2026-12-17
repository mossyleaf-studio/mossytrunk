<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Process\Process;

final class MigrationsDiffTest extends KernelTestCase
{
    public function testTheMigrationsDiffRunsOutsideATransactionFindsNoChangeAndLeavesNoSchemaProbeTable(): void
    {
        $projectDir = self::getContainer()->getParameter('kernel.project_dir');

        $process = new Process([\PHP_BINARY, 'bin/console', 'doctrine:migrations:diff', '--no-interaction', '--env=test'], $projectDir);
        $process->setTimeout(120)->run();

        self::assertStringContainsString('No changes detected', $process->getOutput().$process->getErrorOutput());
        self::assertNull(self::getContainer()->get(Connection::class)->fetchOne("SELECT to_regclass('schema_subscriber_check_')"));
    }
}
