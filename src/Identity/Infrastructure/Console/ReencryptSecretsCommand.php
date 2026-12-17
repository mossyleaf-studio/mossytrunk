<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Console;

use App\Identity\Application\ReencryptSecrets\ReencryptSecretsHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:secrets:reencrypt', description: 'Rewrites the secrets still stored in the legacy v1 format as v2, in every workspace')]
final readonly class ReencryptSecretsCommand
{
    public function __construct(private ReencryptSecretsHandler $handler)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $output->writeln(\sprintf('%d secrets rewritten as v2.', ($this->handler)()));

        return Command::SUCCESS;
    }
}
