<?php

declare(strict_types=1);

namespace App\Identity\Domain\Exception;

final class WorkspaceNameTaken extends InvalidAccount
{
    public function __construct(string $name)
    {
        parent::__construct('identity.workspace_name_taken', ['name' => $name]);
    }
}
