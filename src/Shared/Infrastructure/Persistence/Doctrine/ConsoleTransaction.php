<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine;

use App\Shared\Application\OwnTransaction;
use App\Shared\Application\Transaction;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Event\ConsoleErrorEvent;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final class ConsoleTransaction
{
    private const string PREFIX = 'app:';

    private bool $open = false;

    public function __construct(private readonly Connection $connection, private readonly Transaction $transaction)
    {
    }

    #[AsEventListener(event: ConsoleEvents::COMMAND)]
    public function begin(ConsoleCommandEvent $event): void
    {
        $command = $event->getCommand();
        if (null === $command || !str_starts_with($command->getName() ?? '', self::PREFIX) || $this->managesItsOwn($command)) {
            return;
        }

        $this->connection->beginTransaction();
        $this->open = true;
    }

    #[AsEventListener(event: ConsoleEvents::ERROR)]
    public function abandon(ConsoleErrorEvent $event): void
    {
        $this->rollBack();
    }

    #[AsEventListener(event: ConsoleEvents::TERMINATE)]
    public function finish(ConsoleTerminateEvent $event): void
    {
        if (!$this->open) {
            return;
        }
        if (0 !== $event->getExitCode()) {
            $this->rollBack();

            return;
        }

        $this->open = false;
        try {
            $this->transaction->saveChanges();
            $this->connection->commit();
        } catch (\Throwable $failure) {
            $this->undo();

            throw $failure;
        }
    }

    private function rollBack(): void
    {
        if ($this->open) {
            $this->open = false;
            $this->undo();
        }
    }

    private function managesItsOwn(Command $command): bool
    {
        $code = $command->getCode();
        $class = $code instanceof \Closure ? (new \ReflectionFunction($code))->getClosureScopeClass() : new \ReflectionClass($command);

        return [] !== $class?->getAttributes(OwnTransaction::class);
    }

    private function undo(): void
    {
        if ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
    }
}
