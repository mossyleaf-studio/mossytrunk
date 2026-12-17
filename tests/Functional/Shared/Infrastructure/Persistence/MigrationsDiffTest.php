<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Infrastructure\Persistence;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Process\Process;

final class MigrationsDiffTest extends KernelTestCase
{
    public function testTheMigrationsDiffRunsOutsideATransactionAndFindsNoChange(): void
    {
        $projectDir = self::getContainer()->getParameter('kernel.project_dir');

        $process = new Process([\PHP_BINARY, 'bin/console', 'doctrine:migrations:diff', '--no-interaction', '--env=test'], $projectDir);
        $process->setTimeout(120)->run();

        self::assertStringContainsString('No changes detected', $process->getOutput().$process->getErrorOutput());
    }
}
