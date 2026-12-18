<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine;

use App\Shared\Application\Transaction;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineTransaction implements Transaction
{
    public function __construct(private EntityManagerInterface $entityManager, private Connection $connection)
    {
    }

    public function saveChanges(): void
    {
        if (!$this->connection->isTransactionActive()) {
            throw new NoTransactionOpen();
        }

        $this->entityManager->flush();
    }
}
