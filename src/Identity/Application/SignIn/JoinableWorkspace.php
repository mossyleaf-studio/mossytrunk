<?php

declare(strict_types=1);

namespace App\Identity\Application\SignIn;

use App\Identity\Application\Workspace\WorkspaceOpening;
use App\Identity\Domain\Exception\WorkspaceNameTaken;
use App\Identity\Domain\Workspace;
use App\Identity\Domain\WorkspaceRepository;

final readonly class JoinableWorkspace
{
    private const int OWN_WORKSPACE_NAME_LENGTH = 90;

    public function __construct(
        private WorkspaceRepository $workspaces,
        private WorkspaceOpening $opening,
    ) {
    }

    public function workspaceFor(SignIn $command, string $email): Workspace
    {
        $invited = trim($command->workspace ?? '');
        if ('' !== $invited) {
            return $this->workspaces->findInvitedByName($invited) ?? $this->openInvited($invited);
        }

        $base = mb_substr(trim($command->name ?? '') ?: $email, 0, self::OWN_WORKSPACE_NAME_LENGTH);
        $name = $base;
        for ($rank = 2; $this->workspaces->nameTaken($name); ++$rank) {
            $name = \sprintf('%s (%d)', $base, $rank);
        }

        return $this->opening->open($name);
    }

    private function openInvited(string $name): Workspace
    {
        if ($this->workspaces->nameTaken($name)) {
            throw new WorkspaceNameTaken($name);
        }

        return $this->opening->openForInvitation($name);
    }
}
