<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Persistence;

use App\Shared\Infrastructure\Persistence\Doctrine\DoctrineTransaction;
use App\Shared\Infrastructure\Persistence\Doctrine\NoTransactionOpen;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class DoctrineTransactionTest extends TestCase
{
    public function testItRefusesToSaveWhenNoTransactionIsOpen(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('flush');
        $connection = $this->createStub(Connection::class);
        $connection->method('isTransactionActive')->willReturn(false);

        $this->expectException(NoTransactionOpen::class);

        new DoctrineTransaction($entityManager, $connection)->saveChanges();
    }

    public function testItFlushesInsideAnOpenTransaction(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('flush');
        $connection = $this->createStub(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);

        new DoctrineTransaction($entityManager, $connection)->saveChanges();
    }
}
