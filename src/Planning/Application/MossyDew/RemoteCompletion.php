<?php

declare(strict_types=1);

namespace App\Planning\Application\MossyDew;

use App\Planning\Application\TickedDays;
use App\Planning\Domain\Release;
use App\Planning\Domain\ReleaseRepository;
use App\Planning\Domain\SyncedTask;
use App\Planning\Domain\TaskContent;
use App\Shared\Application\Reloading;
use Symfony\Component\Uid\Ulid;

final readonly class RemoteCompletion
{
    public function __construct(
        private ReleaseRepository $releases,
        private Reloading $reloading,
        private TickedDays $tickedDays,
    ) {
    }

    /**
     * @param list<array{SyncedTask, TaskContent}> $observed
     */
    public function __invoke(array $observed): void
    {
        $read = [];
        foreach ($observed as [$task, $remote]) {
            if ($remote->done !== $task->isDone()) {
                $release = $read[(string) $task->releaseId()] ??= $this->read($task->releaseId());
                if (true === $release?->hasStep($task->step())) {
                    $release->tick($task->step(), $remote->done);
                    if ($remote->done) {
                        $this->tickedDays->keep($release);
                    }
                }
            }
            $task->observed($remote);
        }
    }

    private function read(Ulid $releaseId): ?Release
    {
        $release = $this->releases->find($releaseId);
        if (null !== $release) {
            $this->reloading->reload($release);
        }

        return $release;
    }
}
