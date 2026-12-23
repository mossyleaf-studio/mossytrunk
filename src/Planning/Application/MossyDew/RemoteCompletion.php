<?php

declare(strict_types=1);

namespace App\Planning\Application\MossyDew;

use App\Planning\Domain\ReleaseRepository;
use App\Planning\Domain\SyncedTask;
use App\Planning\Domain\TaskContent;
use App\Shared\Application\Reloading;

final readonly class RemoteCompletion
{
    public function __construct(
        private ReleaseRepository $releases,
        private Reloading $reloading,
    ) {
    }

    public function __invoke(SyncedTask $task, TaskContent $remote): void
    {
        if ($remote->done !== $task->isDone()) {
            $this->tick($task, $remote->done);
        }
        $task->observed($remote);
    }

    private function tick(SyncedTask $task, bool $done): void
    {
        $release = $this->releases->find($task->releaseId());
        if (null === $release) {
            return;
        }

        $this->reloading->reload($release);
        if ($release->hasStep($task->step())) {
            $release->tick($task->step(), $done);
        }
    }
}
