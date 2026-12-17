<?php

declare(strict_types=1);

namespace App\Identity\Application\SignIn;

use App\Identity\Application\Workspace\WorkspaceOpening;
use App\Identity\Domain\Exception\WorkspaceNameTaken;
use App\Identity\Domain\Workspace;
use App\Identity\Domain\WorkspaceRepository;
use App\Shared\Application\AtomicChange;
use Symfony\Component\Uid\Ulid;

final readonly class JoinableWorkspace
{
    private const int OWN_WORKSPACE_NAME_LENGTH = 90;
    private const string OWN_WORKSPACE_NAMING = '00000000000000000000000000';

    public function __construct(
        private WorkspaceRepository $workspaces,
        private WorkspaceOpening $opening,
        private AtomicChange $atomically,
    ) {
    }

    public function workspaceFor(SignIn $command, string $email): Workspace
    {
        $invited = trim($command->workspace ?? '');
        if ('' !== $invited) {
            return $this->workspaces->findInvitedByName($invited) ?? $this->openInvited($invited);
        }

        $base = mb_substr(trim($command->name ?? '') ?: $email, 0, self::OWN_WORKSPACE_NAME_LENGTH);

        return $this->atomically->apply(fn (): Workspace => $this->opening->open($this->freeName($base)), Ulid::fromString(self::OWN_WORKSPACE_NAMING));
    }

    private function freeName(string $base): string
    {
        $name = $base;
        for ($rank = 2; $this->workspaces->nameTaken($name); ++$rank) {
            $name = \sprintf('%s (%d)', $base, $rank);
        }

        return $name;
    }

    private function openInvited(string $name): Workspace
    {
        if ($this->workspaces->nameTaken($name)) {
            throw new WorkspaceNameTaken($name);
        }

        return $this->opening->openForInvitation($name);
    }
}
