<?php

declare(strict_types=1);

namespace App\Shared\Application;

use App\Identity\Domain\Workspace;

interface WorkspaceContext
{
    public function current(): Workspace;
}
