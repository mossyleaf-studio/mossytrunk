<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine;

use App\Shared\Application\WorkspaceContext;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Ulid;

final readonly class WorkspaceLock
{
    public function __construct(
        private Connection $connection,
        private WorkspaceContext $workspaces,
    ) {
    }

    public function take(?Ulid $workspace = null): void
    {
        $this->connection->executeStatement(
            'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
            [($workspace ?? $this->workspaces->current()->id())->toRfc4122()],
        );
    }
}
