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
use App\Planning\Domain\MossyDewLinkRepository;
use App\Planning\Domain\PlannedStep;
use App\Planning\Domain\SyncedTaskRepository;
use App\Planning\Infrastructure\MossyDew\FakeMossyDew;
use App\Tests\Support\SyncsMossyDew;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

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

    public function testWhileMossyDewIsDownTheChangeIsKeptAndSentByTheNextSync(): void
    {
        self::mossyDew()->goDown();
        self::getContainer()->get(TickReleaseStepHandler::class)($this->release, 'Croquis', true);
        self::sync();

        self::assertSame(['Croquis' => true], self::stepsDone());
        self::assertSame('unreachable', self::linkOf($this->user)->error);

        self::mossyDew()->goDown(false);
        self::sync();

        self::assertTrue(self::remoteTasks('mdp_alice')[self::SKETCH]->content->done);
        self::assertNull(self::linkOf($this->user)->error);
    }

    public function testOneUsersRefusedTokenDoesNotStopTheOthers(): void
    {
        $refused = self::createMember('Atelier');
        self::linkMossyDew($refused, FakeMossyDew::REFUSED_TOKEN);
        self::getContainer()->get(TickReleaseStepHandler::class)($this->release, 'Croquis', true);

        self::sync();

        self::assertSame('refused', self::linkOf($refused)->error);
        self::assertNull(self::linkOf($this->user)->error);
        self::assertTrue(self::remoteTasks('mdp_alice')[self::SKETCH]->content->done);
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
