<?php

declare(strict_types=1);

namespace App\Tests\Functional\Planning\Application;

use App\Identity\Domain\User;
use App\Planning\Application\ChooseMossyDewProject\ChooseMossyDewProjectHandler;
use App\Planning\Application\LinkMossyDew\LinkMossyDewHandler;
use App\Planning\Application\MossyDew\RemoteTask;
use App\Planning\Application\ReplanRelease\ReplanRelease;
use App\Planning\Application\ReplanRelease\ReplanReleaseHandler;
use App\Planning\Application\TickReleaseStep\TickReleaseStepHandler;
use App\Planning\Application\UnlinkMossyDew\UnlinkMossyDewHandler;
use App\Planning\Domain\MossyDewLinkRepository;
use App\Planning\Domain\PlannedStep;
use App\Planning\Domain\SyncedTaskRepository;
use App\Planning\Domain\TaskContent;
use App\Planning\Infrastructure\MossyDew\FakeMossyDew;
use App\Tests\Support\SyncsMossyDew;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Ulid;

final class MossyDewCompletionTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use SyncsMossyDew;

    private const string SKETCH = 'Croquis · Collection Forêt';

    private User $user;

    private string $release;

    protected function setUp(): void
    {
        $this->user = self::actAsMemberOf();
        self::mockTime('2026-11-09 10:00');
        self::withoutRestDay();
        self::linkMossyDew($this->user, 'mdp_alice');
        $this->release = self::releaseOfCollection('Forêt', '2026-11-20', null, [new PlannedStep('Croquis', 2)]);
        self::sync();
    }

    public function testCompletingOrReopeningTheTaskTicksOrUnticksTheStepAndTheTasksOfTheOtherUsers(): void
    {
        self::linkMossyDew(self::createMember('Atelier'), 'mdp_bruno');
        self::sync();
        $id = self::remoteTasks('mdp_alice')[self::SKETCH]->id;

        self::mossyDew()->setDone('mdp_alice', $id, true);
        self::sync();

        self::assertSame(['Croquis' => true], self::stepsDone());
        self::assertTrue(self::remoteTasks('mdp_bruno')[self::SKETCH]->content->done);

        self::mossyDew()->setDone('mdp_alice', $id, false);
        self::sync();

        self::assertSame(['Croquis' => false], self::stepsDone());
        self::assertFalse(self::remoteTasks('mdp_bruno')[self::SKETCH]->content->done);
    }

    public function testSeveralStepsOfAReleaseCompletedOrReopenedBeforeOneSyncAreAllKept(): void
    {
        self::getContainer()->get(ReplanReleaseHandler::class)(new ReplanRelease($this->release, new \DateTimeImmutable('2026-11-20'), null, [new PlannedStep('Croquis', 2), new PlannedStep('Impression', 1)]));
        self::sync();

        foreach ([true, false] as $done) {
            foreach (self::remoteTasks('mdp_alice') as $task) {
                self::mossyDew()->setDone('mdp_alice', $task->id, $done);
            }
            self::sync();

            self::assertSame(['Croquis' => $done, 'Impression' => $done], self::stepsDone());
            self::assertSame([$done, $done], array_values(array_map(static fn (RemoteTask $task): bool => $task->content->done, self::remoteTasks('mdp_alice'))));
        }
    }

    public function testTickingOrUntickingTheStepCompletesOrReopensTheTask(): void
    {
        $tick = self::getContainer()->get(TickReleaseStepHandler::class);

        $tick($this->release, 'Croquis', true);
        self::sync();
        self::assertTrue(self::remoteTasks('mdp_alice')[self::SKETCH]->content->done);

        self::getContainer()->get(TickReleaseStepHandler::class)($this->release, 'Croquis', false);
        self::sync();
        self::assertFalse(self::remoteTasks('mdp_alice')[self::SKETCH]->content->done);
        self::assertSame(['Croquis' => false], self::stepsDone());
    }

    public function testATaskDeletedInMossyDewIsNotRecreatedAndKeepsItsStep(): void
    {
        self::mossyDew()->delete('mdp_alice', self::remoteTasks('mdp_alice')[self::SKETCH]->id);
        self::sync();
        $link = self::getContainer()->get(MossyDewLinkRepository::class)->ofUser($this->user->id());
        self::assertNotNull($link);
        self::assertTrue(self::getContainer()->get(SyncedTaskRepository::class)->ofLink($link)[0]->isGone());
        self::getContainer()->get(TickReleaseStepHandler::class)($this->release, 'Croquis', true);
        self::sync();

        self::assertSame([], self::remoteTasks('mdp_alice'));
        self::assertSame(['Croquis' => true], self::stepsDone());
        self::assertNull(self::linkOf($this->user)->error);
    }

    public function testATaskFoundMissingWhenSentIsRememberedAsDeleted(): void
    {
        self::mossyDew()->delete('mdp_alice', self::remoteTasks('mdp_alice')[self::SKETCH]->id);
        self::getContainer()->get(Connection::class)->executeStatement("UPDATE mossydew_link SET changes_cursor = '999'");
        self::getContainer()->get(TickReleaseStepHandler::class)($this->release, 'Croquis', true);

        self::sync();

        $link = self::getContainer()->get(MossyDewLinkRepository::class)->ofUser($this->user->id());
        self::assertNotNull($link);
        self::assertNull($link->failure());
        self::assertTrue(self::getContainer()->get(SyncedTaskRepository::class)->ofLink($link)[0]->isGone());
        self::assertSame([], self::remoteTasks('mdp_alice'));
    }

    public function testEditingTheTaskDoesNotUntickAStepTickedMeanwhile(): void
    {
        self::getContainer()->get(TickReleaseStepHandler::class)($this->release, 'Croquis', true);
        $task = self::remoteTasks('mdp_alice')[self::SKETCH];
        self::mossyDew()->update('mdp_alice', new RemoteTask($task->id, 'Mat', $task->content));

        self::sync();

        self::assertSame(['Croquis' => true], self::stepsDone());
        self::assertTrue(self::remoteTasks('mdp_alice')[self::SKETCH]->content->done);
    }

    public function testACompletionThatCannotBeReadIsNotOverwritten(): void
    {
        self::mossyDew()->setDone('mdp_alice', self::remoteTasks('mdp_alice')[self::SKETCH]->id, true);
        self::getContainer()->get(ReplanReleaseHandler::class)(new ReplanRelease($this->release, new \DateTimeImmutable('2026-11-27'), null, [new PlannedStep('Croquis', 2)]));
        self::mossyDew()->loseChanges();

        self::sync();

        self::assertTrue(self::remoteTasks('mdp_alice')[self::SKETCH]->content->done);
        self::assertSame('rejected', self::linkOf($this->user)->error);
    }

    public function testACompletionMadeAfterTheChangesWereReadIsNotUndone(): void
    {
        self::getContainer()->get(ReplanReleaseHandler::class)(new ReplanRelease($this->release, new \DateTimeImmutable('2026-11-27'), null, [new PlannedStep('Croquis', 2)]));
        self::mossyDew()->setDone('mdp_alice', self::remoteTasks('mdp_alice')[self::SKETCH]->id, true);
        self::getContainer()->get(Connection::class)->executeStatement("UPDATE mossydew_link SET changes_cursor = '999'");

        self::sync();

        self::assertSame(['Croquis' => true], self::stepsDone());
        self::assertTrue(self::remoteTasks('mdp_alice')[self::SKETCH]->content->done);
    }

    public function testLinkingAgainCompletesTheStepsTickedMeanwhileAndDeletesTheTasksOfTheRemovedOnes(): void
    {
        self::getContainer()->get(ReplanReleaseHandler::class)(new ReplanRelease($this->release, new \DateTimeImmutable('2026-11-20'), null, [new PlannedStep('Croquis', 2), new PlannedStep('Impression', 1), new PlannedStep('Photos', 1)]));
        self::sync();
        $elsewhere = 'mossytrunk:'.new Ulid().':'.new Ulid().':step';
        self::mossyDew()->create('mdp_alice', $elsewhere, new TaskContent('Ailleurs', null, null, FakeMossyDew::PROJECT, false));
        self::mossyDew()->create('mdp_alice', 'mine', new TaskContent('À moi', null, null, FakeMossyDew::PROJECT, false));

        self::getContainer()->get(UnlinkMossyDewHandler::class)($this->user->id());
        self::getContainer()->get(ReplanReleaseHandler::class)(new ReplanRelease($this->release, new \DateTimeImmutable('2026-11-20'), null, [new PlannedStep('Croquis', 2), new PlannedStep('Photos', 1)]));
        self::getContainer()->get(TickReleaseStepHandler::class)($this->release, 'Croquis', true);
        self::getContainer()->get(TickReleaseStepHandler::class)($this->release, 'Photos', true);
        self::linkMossyDew($this->user, 'mdp_alice');
        self::sync();

        self::assertSame(['Ailleurs', self::SKETCH, 'Photos · Collection Forêt', 'À moi'], array_keys(self::remoteTasks('mdp_alice')));
        self::assertTrue(self::remoteTasks('mdp_alice')[self::SKETCH]->content->done);
        self::assertTrue(self::remoteTasks('mdp_alice')['Photos · Collection Forêt']->content->done);
        self::assertSame(['Croquis' => true, 'Photos' => true], self::stepsDone());
    }

    public function testATaskAlreadyDoneForAStepWithoutOneTicksItAndStaysDone(): void
    {
        self::getContainer()->get(ReplanReleaseHandler::class)(new ReplanRelease($this->release, new \DateTimeImmutable('2026-11-20'), null, [new PlannedStep('Croquis', 2), new PlannedStep('Impression', 1)]));
        self::mossyDew()->beforeNextCreation(static function (string $externalId): void {
            $task = self::mossyDew()->create('mdp_alice', $externalId, new TaskContent('Impression · Collection Forêt', null, null, FakeMossyDew::PROJECT, false));
            self::mossyDew()->setDone('mdp_alice', $task->id, true);
        });

        self::sync();

        self::assertSame(['Croquis' => false, 'Impression' => true], self::stepsDone());
        self::assertTrue(self::remoteTasks('mdp_alice')['Impression · Collection Forêt']->content->done);
    }

    public function testLinkingAgainFindsTheSameTasksAndTakesTheirCompletion(): void
    {
        self::mossyDew()->setDone('mdp_alice', self::remoteTasks('mdp_alice')[self::SKETCH]->id, true);

        self::getContainer()->get(LinkMossyDewHandler::class)($this->user->id(), ' mdp_alice ');
        self::assertNull(self::linkOf($this->user)->projectId);
        self::getContainer()->get(ChooseMossyDewProjectHandler::class)($this->user->id(), FakeMossyDew::PROJECT);
        self::sync();

        self::assertCount(1, self::remoteTasks('mdp_alice'));
        self::assertTrue(self::remoteTasks('mdp_alice')[self::SKETCH]->content->done);
        self::assertSame(['Croquis' => true], self::stepsDone());
    }
}
