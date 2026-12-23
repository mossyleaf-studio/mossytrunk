<?php

declare(strict_types=1);

namespace App\Tests\Functional\Planning\Application;

use App\Identity\Domain\User;
use App\Planning\Application\CancelRelease\CancelReleaseHandler;
use App\Planning\Application\ReplanRelease\ReplanRelease;
use App\Planning\Application\ReplanRelease\ReplanReleaseHandler;
use App\Planning\Application\TickReleaseStep\TickReleaseStepHandler;
use App\Planning\Domain\PlannedStep;
use App\Planning\Infrastructure\MossyDew\FakeMossyDew;
use App\Tests\Support\SyncsMossyDew;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Ulid;

final class MossyDewFailureTest extends KernelTestCase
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

    public function testATaskMossyDewRejectsDoesNotStopTheOthers(): void
    {
        self::getContainer()->get(ReplanReleaseHandler::class)(new ReplanRelease($this->release, new \DateTimeImmutable('2026-11-20'), null, [new PlannedStep('Croquis', 2), new PlannedStep('Impression', 1)]));
        self::sync();
        $sketch = self::remoteTasks('mdp_alice')[self::SKETCH]->id;
        self::mossyDew()->refuseToComplete($sketch);
        $tick = self::getContainer()->get(TickReleaseStepHandler::class);
        $tick($this->release, 'Croquis', true);
        $tick($this->release, 'Impression', true);

        self::sync();

        self::assertTrue(self::remoteTasks('mdp_alice')['Impression · Collection Forêt']->content->done);
        self::assertFalse(self::remoteTasks('mdp_alice')[self::SKETCH]->content->done);
        self::assertSame('rejected', self::linkOf($this->user)->error);

        self::mossyDew()->refuseToComplete($sketch, false);
        self::sync();

        self::assertTrue(self::remoteTasks('mdp_alice')[self::SKETCH]->content->done);
        self::assertNull(self::linkOf($this->user)->error);
    }

    public function testADeletionMossyDewRejectsDoesNotStopTheOtherOnes(): void
    {
        self::getContainer()->get(ReplanReleaseHandler::class)(new ReplanRelease($this->release, new \DateTimeImmutable('2026-11-20'), null, [new PlannedStep('Croquis', 2), new PlannedStep('Impression', 1)]));
        self::sync();
        self::mossyDew()->refuseToDelete(self::remoteTasks('mdp_alice')[self::SKETCH]->id);
        self::getContainer()->get(CancelReleaseHandler::class)($this->release);

        self::sync();

        self::assertSame([self::SKETCH], array_keys(self::remoteTasks('mdp_alice')));
        self::assertSame('rejected', self::linkOf($this->user)->error);
    }

    public function testALinkDisconnectedDuringItsSyncDoesNotStopTheOthers(): void
    {
        $other = self::createMember('Atelier');
        self::linkMossyDew($other, 'mdp_bruno');
        self::getContainer()->get(ReplanReleaseHandler::class)(new ReplanRelease($this->release, new \DateTimeImmutable('2026-11-20'), null, [new PlannedStep('Croquis', 2), new PlannedStep('Impression', 1)]));
        $connection = self::getContainer()->get(Connection::class);
        self::mossyDew()->beforeNextCreation(function () use ($connection): void {
            $connection->executeStatement('DELETE FROM mossydew_link WHERE user_id = ?', [$this->user->id()->toRfc4122()]);
        });

        self::sync();

        self::assertFalse(self::linkOf($this->user)->linked);
        self::assertCount(2, self::remoteTasks('mdp_bruno'));
        self::assertSame(['2026-11-09T10:00:00+00:00', null], [self::linkOf($other)->syncedAt, self::linkOf($other)->error]);
    }

    public function testADatabaseFailureOfOneUserDoesNotStopTheOthers(): void
    {
        $other = self::createMember('Atelier');
        self::linkMossyDew($other, 'mdp_bruno');
        self::getContainer()->get(ReplanReleaseHandler::class)(new ReplanRelease($this->release, new \DateTimeImmutable('2026-11-20'), null, [new PlannedStep('Croquis', 2), new PlannedStep('Impression', 1)]));
        $connection = self::getContainer()->get(Connection::class);
        self::mossyDew()->beforeNextCreation(function () use ($connection): void {
            $connection->executeStatement(
                "INSERT INTO mossydew_task (id, workspace_id, link_id, release_id, step, task_id, title, done, gone) SELECT gen_random_uuid(), workspace_id, id, ?, 'Impression', 'T0', '', false, false FROM mossydew_link WHERE user_id = ?",
                [Ulid::fromString($this->release)->toRfc4122(), $this->user->id()->toRfc4122()],
            );
        });

        self::sync();

        self::assertSame('failed', self::linkOf($this->user)->error);
        self::assertCount(2, self::remoteTasks('mdp_bruno'));
        self::assertNull(self::linkOf($other)->error);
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
}
