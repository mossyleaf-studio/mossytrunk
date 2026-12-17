<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine;

use App\Shared\Application\Transaction;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Event\ConsoleErrorEvent;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final class ConsoleTransaction
{
    private const string PREFIX = 'app:';
    private const array MANAGING_THEIR_OWN = ['app:encryption:generate-key', 'app:etsy:receipt', 'app:orders:settle-charge', 'app:sumup:transaction'];

    private bool $open = false;

    public function __construct(private readonly Connection $connection, private readonly Transaction $transaction)
    {
    }

    #[AsEventListener(event: ConsoleEvents::COMMAND)]
    public function begin(ConsoleCommandEvent $event): void
    {
        $name = $event->getCommand()?->getName() ?? '';
        if (!str_starts_with($name, self::PREFIX) || \in_array($name, self::MANAGING_THEIR_OWN, true)) {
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
            $this->transaction->commit();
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

    private function undo(): void
    {
        if ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
    }
}
