<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\Persistence\Doctrine;

use App\Planning\Application\MossyDew\SyncLock;
use App\Shared\Application\WorkspaceContext;
use Doctrine\DBAL\Connection;

final readonly class DbalSyncLock implements SyncLock
{
    public function __construct(
        private Connection $connection,
        private WorkspaceContext $workspaces,
    ) {
    }

    public function acquire(): bool
    {
        if (true !== $this->connection->fetchOne('SELECT pg_try_advisory_lock(hashtextextended(?, 0))', [$this->key('waiting')])) {
            return false;
        }

        try {
            $this->connection->fetchOne('SELECT pg_advisory_lock(hashtextextended(?, 0))', [$this->key('running')]);
        } finally {
            $this->unlock('waiting');
        }

        return true;
    }

    public function release(): void
    {
        $this->unlock('running');
    }

    private function unlock(string $queue): void
    {
        $this->connection->fetchOne('SELECT pg_advisory_unlock(hashtextextended(?, 0))', [$this->key($queue)]);
    }

    private function key(string $queue): string
    {
        return \sprintf('mossydew %s %s', $queue, $this->workspaces->current()->id()->toRfc4122());
    }
}
