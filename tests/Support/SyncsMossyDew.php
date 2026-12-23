<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Design\Application\CreateCollection\CreateCollectionHandler;
use App\Identity\Domain\User;
use App\Planning\Application\ChooseMossyDewProject\ChooseMossyDewProjectHandler;
use App\Planning\Application\DefinePlanningSettings\DefinePlanningSettings;
use App\Planning\Application\DefinePlanningSettings\DefinePlanningSettingsHandler;
use App\Planning\Application\GetMossyDewLink\GetMossyDewLinkHandler;
use App\Planning\Application\GetMossyDewLink\MossyDewLinkView;
use App\Planning\Application\GetPlanning\GetPlanningHandler;
use App\Planning\Application\LinkMossyDew\LinkMossyDewHandler;
use App\Planning\Application\MossyDew\RemoteTask;
use App\Planning\Application\PlanCollectionRelease\PlanCollectionRelease;
use App\Planning\Application\PlanCollectionRelease\PlanCollectionReleaseHandler;
use App\Planning\Application\SyncMossyDew\SyncMossyDewHandler;
use App\Planning\Domain\PlannedStep;
use App\Planning\Infrastructure\MossyDew\FakeMossyDew;
use Doctrine\ORM\EntityManagerInterface;

trait SyncsMossyDew
{
    use ActsAsUser;

    protected static function mossyDew(): FakeMossyDew
    {
        return self::getContainer()->get(FakeMossyDew::class);
    }

    protected static function linkMossyDew(User $user, string $token, string $project = FakeMossyDew::PROJECT): void
    {
        self::getContainer()->get(LinkMossyDewHandler::class)($user->id(), $token);
        self::getContainer()->get(ChooseMossyDewProjectHandler::class)($user->id(), $project);
    }

    protected static function sync(): void
    {
        self::getContainer()->get(SyncMossyDewHandler::class)();
        self::getContainer()->get(EntityManagerInterface::class)->clear();
    }

    protected static function linkOf(User $user): MossyDewLinkView
    {
        return self::getContainer()->get(GetMossyDewLinkHandler::class)($user->id());
    }

    /**
     * @return array<string, RemoteTask>
     */
    protected static function remoteTasks(string $token): array
    {
        $tasks = [];
        foreach (self::mossyDew()->tasksOf($token) as $task) {
            $tasks[$task->content->title] = $task;
        }
        ksort($tasks);

        return $tasks;
    }

    /**
     * @return array<string, bool>
     */
    protected static function stepsDone(): array
    {
        $done = [];
        foreach (self::getContainer()->get(GetPlanningHandler::class)()->releases as $release) {
            foreach ($release->steps as $step) {
                $done[$step['label']] = $step['done'];
            }
        }
        ksort($done);

        return $done;
    }

    protected static function withoutRestDay(): void
    {
        self::getContainer()->get(DefinePlanningSettingsHandler::class)(new DefinePlanningSettings([], 3, null));
    }

    /**
     * @param list<PlannedStep> $steps
     */
    protected static function releaseOfCollection(string $name, ?string $day, ?string $eventId, array $steps): string
    {
        $collectionId = (string) self::getContainer()->get(CreateCollectionHandler::class)($name, null);

        return (string) self::getContainer()->get(PlanCollectionReleaseHandler::class)(new PlanCollectionRelease($collectionId, null === $day ? null : new \DateTimeImmutable($day), $eventId, $steps));
    }
}
