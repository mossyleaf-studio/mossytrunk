<?php

declare(strict_types=1);

namespace App\Planning\Application\MossyDew;

use App\Identity\Domain\Language;
use App\Identity\Domain\UserRepository;
use App\Planning\Application\PlanningCalendar;
use App\Planning\Application\ReleaseViews;
use App\Planning\Domain\MossyDewLink;
use App\Planning\Domain\ReleaseRepository;
use App\Planning\Domain\TaskContent;
use Symfony\Component\Uid\Ulid;

final readonly class DesiredTasks
{
    public function __construct(
        private ReleaseRepository $releases,
        private ReleaseViews $views,
        private PlanningCalendar $calendar,
        private UserRepository $users,
        private TaskTitle $title,
    ) {
    }

    /**
     * @return array<string, DesiredTask>
     */
    public function __invoke(MossyDewLink $link): array
    {
        $locale = ($this->users->get($link->userId())->language() ?? Language::DEFAULT)->value;
        $desired = [];
        foreach ($this->views->of($this->releases->all(), $this->calendar->today()) as $release) {
            foreach ($release->steps as $step) {
                $task = new DesiredTask(
                    Ulid::fromString($release->id),
                    $step['label'],
                    new TaskContent(($this->title)($step['label'], $release->owner, $locale), $step['start'], $step['end'], $link->projectId(), $step['done']),
                    $release->past,
                );
                $desired[$task->key()] = $task;
            }
        }

        return $desired;
    }
}
