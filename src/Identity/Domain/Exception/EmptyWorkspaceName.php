<?php

declare(strict_types=1);

namespace App\Identity\Domain\Exception;

final class EmptyWorkspaceName extends InvalidAccount
{
    public function __construct()
    {
        parent::__construct('identity.empty_workspace_name');
    }
}
