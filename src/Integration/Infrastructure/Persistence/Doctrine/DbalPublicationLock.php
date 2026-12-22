<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Persistence\Doctrine;

use App\Integration\Application\PublicationLock;
use App\Shared\Application\WorkspaceContext;
use Doctrine\DBAL\Connection;

final readonly class DbalPublicationLock implements PublicationLock
{
    public function __construct(
        private Connection $connection,
        private WorkspaceContext $workspaces,
    ) {
    }

    public function acquire(string $service): bool
    {
        return true === $this->connection->fetchOne('SELECT pg_try_advisory_lock(hashtextextended(?, 0))', [$this->key($service)]);
    }

    public function release(string $service): void
    {
        $this->connection->fetchOne('SELECT pg_advisory_unlock(hashtextextended(?, 0))', [$this->key($service)]);
    }

    private function key(string $service): string
    {
        return \sprintf('publication %s %s', $this->workspaces->current()->id()->toRfc4122(), $service);
    }
}
