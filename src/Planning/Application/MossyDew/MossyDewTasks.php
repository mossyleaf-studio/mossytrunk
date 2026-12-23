<?php

declare(strict_types=1);

namespace App\Planning\Application\MossyDew;

use App\Planning\Domain\TaskContent;

interface MossyDewTasks
{
    public function create(string $token, string $externalId, TaskContent $content): RemoteTask;

    public function find(string $token, string $id): ?RemoteTask;

    public function update(string $token, RemoteTask $task): void;

    public function setDone(string $token, string $id, bool $done): void;

    public function delete(string $token, string $id): void;
}
