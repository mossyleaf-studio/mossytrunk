<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Persistence;

use App\Shared\Infrastructure\Persistence\Doctrine\NoTransactionOpen;
use App\Shared\Infrastructure\Persistence\Doctrine\RefuseWritesOutsideTransaction;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RefuseWritesOutsideTransactionTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function writes(): iterable
    {
        yield 'insert' => ['INSERT INTO product (id) VALUES (1)'];
        yield 'update' => ['UPDATE stock_item SET variant = NULL'];
        yield 'delete' => ["  delete from stock_item WHERE variant = 'A4'"];
    }

    #[DataProvider('writes')]
    public function testItRefusesAWriteWhenNoTransactionIsOpen(string $sql): void
    {
        $connection = $this->connection(new \PDO('sqlite::memory:'));

        foreach ([static fn () => $connection->exec($sql), static fn () => $connection->query($sql), static fn () => $connection->prepare($sql)] as $run) {
            try {
                $run();
                self::fail('The write should have been refused.');
            } catch (NoTransactionOpen) {
                self::addToAssertionCount(1);
            }
        }
    }

    #[DataProvider('writes')]
    public function testItLetsAWriteThroughInsideATransaction(string $sql): void
    {
        $native = new \PDO('sqlite::memory:');
        $native->beginTransaction();
        $connection = $this->connection($native);

        $connection->exec($sql);
        $connection->query($sql);
        $connection->prepare($sql);

        $this->expectNotToPerformAssertions();
    }

    public function testItLetsReadsAndSavepointsThroughWithoutATransaction(): void
    {
        $connection = $this->connection(new \PDO('sqlite::memory:'));

        $connection->exec('SELECT 1');
        $connection->query('SELECT * FROM stock_item');
        $connection->prepare('SELECT 1');
        $connection->exec('SAVEPOINT doctrine_savepoint_1');
        $connection->exec('INSERT INTO schema_subscriber_check_ (random_key) VALUES (:key)');
        $connection->exec("DELETE FROM schema_subscriber_check_ WHERE random_key = 'x'");

        $this->expectNotToPerformAssertions();
    }

    private function connection(\PDO $native): Connection
    {
        $inner = $this->createStub(Connection::class);
        $inner->method('getNativeConnection')->willReturn($native);
        $inner->method('exec')->willReturn(0);
        $inner->method('query')->willReturn($this->createStub(Result::class));
        $inner->method('prepare')->willReturn($this->createStub(Statement::class));
        $driver = $this->createStub(Driver::class);
        $driver->method('connect')->willReturn($inner);

        return new RefuseWritesOutsideTransaction()->wrap($driver)->connect([]);
    }
}
