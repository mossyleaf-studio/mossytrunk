<?php

declare(strict_types=1);

namespace App\Tests\Functional\Planning\Application;

use App\Design\Application\CreateDesign\CreateDesign;
use App\Design\Application\CreateDesign\CreateDesignHandler;
use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Event\Application\UpdateEvent\UpdateEvent;
use App\Event\Application\UpdateEvent\UpdateEventHandler;
use App\Identity\Domain\User;
use App\Planning\Application\CancelRelease\CancelReleaseHandler;
use App\Planning\Application\ChooseMossyDewProject\ChooseMossyDewProjectHandler;
use App\Planning\Application\MossyDew\RemoteTask;
use App\Planning\Application\PlanDesignRelease\PlanDesignRelease;
use App\Planning\Application\PlanDesignRelease\PlanDesignReleaseHandler;
use App\Planning\Application\ReplanLate\Apply\ReplanLateHandler;
use App\Planning\Application\ReplanRelease\ReplanRelease;
use App\Planning\Application\ReplanRelease\ReplanReleaseHandler;
use App\Planning\Application\TickReleaseStep\TickReleaseStepHandler;
use App\Planning\Application\UnlinkMossyDew\UnlinkMossyDewHandler;
use App\Planning\Domain\MossyDewLinkRepository;
use App\Planning\Domain\PlannedStep;
use App\Planning\Domain\TaskContent;
use App\Planning\Infrastructure\MossyDew\FakeMossyDew;
use App\Tests\Support\SyncsMossyDew;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class MossyDewSyncTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use SyncsMossyDew;

    private User $user;

    protected function setUp(): void
    {
        $this->user = self::actAsMemberOf();
        self::mockTime('2026-11-09 10:00');
        self::withoutRestDay();
    }

    public function testEveryStepLeftToDoIsOneTaskOfEachLinkedUserAndSyncingTwiceCreatesNothingTwice(): void
    {
        $other = self::createMember('Atelier');
        $unlinked = self::createMember('Atelier');
        self::linkMossyDew($this->user, 'mdp_alice');
        self::linkMossyDew($other, 'mdp_bruno', FakeMossyDew::OTHER_PROJECT);
        self::releaseOfCollection('Forêt', '2026-11-20', null, [new PlannedStep('Croquis', 2), new PlannedStep('Déjà fait', 1, done: true)]);
        $design = (string) self::getContainer()->get(CreateDesignHandler::class)(new CreateDesign('Renard', null));
        self::getContainer()->get(PlanDesignReleaseHandler::class)(new PlanDesignRelease($design, new \DateTimeImmutable('2026-11-20'), null, [new PlannedStep('Photos', 1)]));

        self::sync();
        self::sync();

        $tasks = self::remoteTasks('mdp_alice');
        self::assertSame(['Croquis · Collection Forêt', 'Photos · Design Renard'], array_keys($tasks));
        $sketch = $tasks['Croquis · Collection Forêt']->content;
        self::assertSame(['2026-11-17', '2026-11-18', FakeMossyDew::PROJECT, false], [$sketch->plannedOn, $sketch->dueOn, $sketch->projectId, $sketch->done]);
        self::assertSame([FakeMossyDew::OTHER_PROJECT, FakeMossyDew::OTHER_PROJECT], array_values(array_map(static fn (RemoteTask $task): ?string => $task->content->projectId, self::remoteTasks('mdp_bruno'))));
        self::assertSame([], self::remoteTasks('mdp_nobody'));
        self::assertFalse(self::linkOf($unlinked)->linked);
        self::assertSame(['2026-11-09T10:00:00+00:00', null], [self::linkOf($this->user)->syncedAt, self::linkOf($this->user)->error]);
    }

    public function testMovingAnEventMovesTheTasksOfItsReleasesAndKeepsWhatWasAddedInMossyDew(): void
    {
        self::linkMossyDew($this->user, 'mdp_alice');
        $event = (string) self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2026-12-05'), new \DateTimeImmutable('2026-12-06')));
        self::releaseOfCollection('Forêt', null, $event, [new PlannedStep('Impression', 3)]);
        self::sync();
        $task = self::remoteTasks('mdp_alice')['Impression · Collection Forêt'];
        self::mossyDew()->update('mdp_alice', new RemoteTask($task->id, 'Papier mat', $task->content->in('mine')));

        self::getContainer()->get(UpdateEventHandler::class)(new UpdateEvent($event, 'Salon', 'Lyon', new \DateTimeImmutable('2026-12-12'), new \DateTimeImmutable('2026-12-13')));
        self::sync();

        $moved = self::remoteTasks('mdp_alice')['Impression · Collection Forêt'];
        self::assertSame([$task->id, 'Papier mat', '2026-12-07', '2026-12-09', 'mine'], [$moved->id, $moved->notes, $moved->content->plannedOn, $moved->content->dueOn, $moved->content->projectId]);
    }

    public function testATitleOrADateChangedInMossyDewIsPutBack(): void
    {
        self::linkMossyDew($this->user, 'mdp_alice');
        self::releaseOfCollection('Forêt', '2026-11-20', null, [new PlannedStep('Croquis', 2)]);
        self::sync();
        $task = self::remoteTasks('mdp_alice')['Croquis · Collection Forêt'];
        self::mossyDew()->update('mdp_alice', new RemoteTask($task->id, null, new TaskContent('Renommée', '2026-11-10', null, FakeMossyDew::PROJECT, false)));

        self::sync();

        self::assertEquals($task->content, self::remoteTasks('mdp_alice')['Croquis · Collection Forêt']->content);
    }

    public function testChangingProjectMovesTheOpenTasksOnly(): void
    {
        self::linkMossyDew($this->user, 'mdp_alice');
        $release = self::releaseOfCollection('Forêt', '2026-11-20', null, [new PlannedStep('Croquis', 2), new PlannedStep('Impression', 1)]);
        self::sync();
        self::getContainer()->get(TickReleaseStepHandler::class)($release, 'Croquis', true);
        self::sync();

        self::getContainer()->get(ChooseMossyDewProjectHandler::class)($this->user->id(), FakeMossyDew::OTHER_PROJECT);
        self::sync();

        $tasks = self::remoteTasks('mdp_alice');
        self::assertSame([FakeMossyDew::PROJECT, FakeMossyDew::OTHER_PROJECT], [$tasks['Croquis · Collection Forêt']->content->projectId, $tasks['Impression · Collection Forêt']->content->projectId]);

        self::getContainer()->get(TickReleaseStepHandler::class)($release, 'Croquis', false);
        self::sync();

        self::assertSame([FakeMossyDew::OTHER_PROJECT, false], [self::remoteTasks('mdp_alice')['Croquis · Collection Forêt']->content->projectId, self::remoteTasks('mdp_alice')['Croquis · Collection Forêt']->content->done]);

        $printing = self::remoteTasks('mdp_alice')['Impression · Collection Forêt'];
        self::mossyDew()->update('mdp_alice', new RemoteTask($printing->id, null, $printing->content->in('mine')));
        self::getContainer()->get(ReplanReleaseHandler::class)(new ReplanRelease($release, new \DateTimeImmutable('2026-11-27'), null, [new PlannedStep('Croquis', 2), new PlannedStep('Impression', 1)]));
        self::sync();

        self::assertSame('mine', self::remoteTasks('mdp_alice')['Impression · Collection Forêt']->content->projectId);
    }

    public function testARemovedStepOrACancelledReleaseDeletesItsOpenTasksOnly(): void
    {
        self::linkMossyDew($this->user, 'mdp_alice');
        $release = self::releaseOfCollection('Forêt', '2026-11-20', null, [new PlannedStep('Croquis', 2), new PlannedStep('Fichiers', 1), new PlannedStep('Impression', 1)]);
        self::sync();
        self::getContainer()->get(TickReleaseStepHandler::class)($release, 'Croquis', true);
        self::sync();

        self::getContainer()->get(ReplanReleaseHandler::class)(new ReplanRelease($release, new \DateTimeImmutable('2026-11-20'), null, [new PlannedStep('Impression', 1)]));
        self::sync();
        self::assertSame(['Croquis · Collection Forêt', 'Impression · Collection Forêt'], array_keys(self::remoteTasks('mdp_alice')));

        self::getContainer()->get(CancelReleaseHandler::class)($release);
        self::sync();
        self::assertSame(['Croquis · Collection Forêt'], array_keys(self::remoteTasks('mdp_alice')));
    }

    public function testAFinishedStepAddedBackIsNotTickedByItsOldTask(): void
    {
        self::linkMossyDew($this->user, 'mdp_alice');
        $release = self::releaseOfCollection('Forêt', '2026-11-20', null, [new PlannedStep('Croquis', 2)]);
        self::sync();
        self::getContainer()->get(TickReleaseStepHandler::class)($release, 'Croquis', true);
        self::sync();

        foreach (['Photos', 'Croquis'] as $step) {
            self::getContainer()->get(ReplanReleaseHandler::class)(new ReplanRelease($release, new \DateTimeImmutable('2026-11-20'), null, [new PlannedStep($step, 2)]));
            self::sync();
        }

        self::assertSame(['Croquis' => false], self::stepsDone());
        self::assertFalse(self::remoteTasks('mdp_alice')['Croquis · Collection Forêt']->content->done);
    }

    public function testADoneTaskDeletedInMossyDewIsForgottenWithItsStep(): void
    {
        self::linkMossyDew($this->user, 'mdp_alice');
        $release = self::releaseOfCollection('Forêt', '2026-11-20', null, [new PlannedStep('Croquis', 2)]);
        self::sync();
        self::getContainer()->get(TickReleaseStepHandler::class)($release, 'Croquis', true);
        self::sync();
        self::mossyDew()->delete('mdp_alice', self::remoteTasks('mdp_alice')['Croquis · Collection Forêt']->id);
        self::sync();

        foreach (['Photos', 'Croquis'] as $step) {
            self::getContainer()->get(ReplanReleaseHandler::class)(new ReplanRelease($release, new \DateTimeImmutable('2026-11-20'), null, [new PlannedStep($step, 2)]));
            self::sync();
        }

        self::assertSame(['Croquis · Collection Forêt'], array_keys(self::remoteTasks('mdp_alice')));
    }

    public function testAStepAddedBackGetsATaskAgain(): void
    {
        self::linkMossyDew($this->user, 'mdp_alice');
        $release = self::releaseOfCollection('Forêt', '2026-11-20', null, [new PlannedStep('Croquis', 2)]);
        $replan = static function (string $step) use ($release): void {
            self::getContainer()->get(ReplanReleaseHandler::class)(new ReplanRelease($release, new \DateTimeImmutable('2026-11-20'), null, [new PlannedStep($step, 2)]));
            self::sync();
        };
        self::sync();

        $replan('Photos');
        $replan('Croquis');

        self::assertSame(['Croquis · Collection Forêt'], array_keys(self::remoteTasks('mdp_alice')));
    }

    public function testAPastReleaseGetsNoNewTaskButItsTasksStillFollowIt(): void
    {
        self::linkMossyDew($this->user, 'mdp_alice');
        $release = self::releaseOfCollection('Forêt', '2026-11-20', null, [new PlannedStep('Croquis', 2)]);
        self::releaseOfCollection('Été', '2026-11-01', null, [new PlannedStep('Photos', 1)]);
        self::sync();

        self::getContainer()->get(ReplanReleaseHandler::class)(new ReplanRelease($release, new \DateTimeImmutable('2026-11-05'), null, [new PlannedStep('Croquis', 2)]));
        self::sync();

        self::assertSame(['2026-11-03'], array_values(array_map(static fn (RemoteTask $task): ?string => $task->content->plannedOn, self::remoteTasks('mdp_alice'))));
    }

    public function testTheTasksFollowTheDatesOfLateWorkPlannedAgain(): void
    {
        self::linkMossyDew($this->user, 'mdp_alice');
        $release = self::releaseOfCollection('Forêt', '2026-11-20', null, [new PlannedStep('Croquis', 2)]);
        self::sync();

        self::mockTime('2026-11-25 10:00');
        self::getContainer()->get(ReplanLateHandler::class)([$release => null]);
        self::sync();

        $task = self::remoteTasks('mdp_alice')['Croquis · Collection Forêt'];
        self::assertSame(['2026-11-25', '2026-11-26'], [$task->content->plannedOn, $task->content->dueOn]);
    }

    public function testATaskThatDidNotChangeIsNotSentAgain(): void
    {
        self::linkMossyDew($this->user, 'mdp_alice');
        self::releaseOfCollection('Forêt', '2026-11-20', null, [new PlannedStep('Croquis', 2)]);
        self::sync();
        $sent = self::mossyDew()->changes('mdp_alice', null)->cursor;

        self::sync();

        self::assertSame([], self::mossyDew()->changes('mdp_alice', $sent)->changed);
        self::assertSame($sent, self::getContainer()->get(MossyDewLinkRepository::class)->ofUser($this->user->id())?->cursor());
    }

    public function testASyncReadsWhatWasSavedWhileItWaited(): void
    {
        self::linkMossyDew($this->user, 'mdp_alice');
        self::releaseOfCollection('Forêt', '2026-11-20', null, [new PlannedStep('Croquis', 2)]);
        self::getContainer()->get(Connection::class)->executeStatement('UPDATE mossydew_link SET project_id = ?', [FakeMossyDew::OTHER_PROJECT]);

        self::sync();

        self::assertSame(FakeMossyDew::OTHER_PROJECT, self::remoteTasks('mdp_alice')['Croquis · Collection Forêt']->content->projectId);
    }

    public function testDisconnectingStopsTheSyncAndLeavesTheTasks(): void
    {
        self::linkMossyDew($this->user, 'mdp_alice');
        $release = self::releaseOfCollection('Forêt', '2026-11-20', null, [new PlannedStep('Croquis', 2)]);
        self::sync();
        self::linkMossyDew(self::createMember('Atelier'), 'mdp_bruno');
        $links = self::getContainer()->get(MossyDewLinkRepository::class);
        $link = $links->ofUser($this->user->id());
        self::assertNotNull($link);
        self::assertSame($link, $links->find($link->id()));

        self::getContainer()->get(UnlinkMossyDewHandler::class)($this->user->id());
        self::assertNull($links->find($link->id()));
        self::getContainer()->get(CancelReleaseHandler::class)($release);
        self::sync();

        self::assertSame(['Croquis · Collection Forêt'], array_keys(self::remoteTasks('mdp_alice')));
        self::assertFalse(self::linkOf($this->user)->linked);
    }
}
