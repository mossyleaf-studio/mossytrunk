<?php

declare(strict_types=1);

namespace App\Tests\Support\WorkspaceFilters;

use App\Identity\Domain\Workspace;
use App\Shared\Application\WorkspaceContext;

final readonly class OwnerWorkspaceContext implements WorkspaceContext
{
    public function __construct(private WorkspaceContext $inner)
    {
    }

    public function current(): Workspace
    {
        return NeutralisedFilters::$owner ?? $this->inner->current();
    }
}
