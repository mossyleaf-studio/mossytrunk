<?php

declare(strict_types=1);

namespace App\Identity\Domain;

use Symfony\Component\Uid\Ulid;

interface WorkspaceRepository
{
    public function add(Workspace $workspace): void;

    public function get(Ulid $id): Workspace;

    public function findByName(string $name): ?Workspace;

    public function findInvitedByName(string $name): ?Workspace;

    public function nameTaken(string $name): bool;
}
