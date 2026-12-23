<?php

declare(strict_types=1);

namespace App\Planning\Application\MossyDew;

use App\Shared\Application\AtomicChange;
use App\Shared\Application\WorkspaceContext;

final readonly class SyncRecord
{
    public function __construct(
        private AtomicChange $atomic,
        private WorkspaceContext $workspaces,
    ) {
    }

    /**
     * @param callable(): void $change
     */
    public function save(callable $change): void
    {
        $this->atomic->apply($change, $this->workspaces->current()->id());
    }
}
