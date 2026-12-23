<?php

declare(strict_types=1);

namespace App\Planning\Application\MossyDew;

use App\Planning\Domain\MossyDewLink;
use App\Planning\Domain\SyncedTask;

final readonly class TaskAdoption
{
    public function __construct(
        private MossyDewTasks $mossyDew,
        private DesiredTasks $desired,
    ) {
    }

    /**
     * @param array<string, RemoteTask> $remote
     *
     * @return list<SyncedTask>
     */
    public function __invoke(MossyDewLink $link, string $token, array $remote): array
    {
        $steps = [];
        foreach (($this->desired)($link) as $wanted) {
            $steps[$wanted->externalId()] = $wanted;
        }

        $ours = DesiredTask::externalIdPrefix($link->workspace()->id());
        $adopted = [];
        foreach ($remote as $task) {
            $externalId = $task->externalId ?? '';
            $wanted = $steps[$externalId] ?? null;
            if (null !== $wanted) {
                $adopted[] = SyncedTask::of($link, $wanted->releaseId, $wanted->step, $task->id, $task->content);
            } elseif (!$task->content->done && str_starts_with($externalId, $ours)) {
                $this->mossyDew->delete($token, $task->id);
            }
        }

        return $adopted;
    }
}
