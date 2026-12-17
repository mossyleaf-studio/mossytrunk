<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine;

use App\Shared\Application\DatabaseProbe;
use Doctrine\DBAL\Connection;

final readonly class DbalDatabaseProbe implements DatabaseProbe
{
    public function __construct(private Connection $connection)
    {
    }

    public function answers(): bool
    {
        try {
            $this->connection->executeQuery('SELECT 1');

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
