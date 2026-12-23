<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning\Domain;

use App\Planning\Domain\MossyDewLink;
use App\Planning\Domain\SyncedTask;
use App\Planning\Domain\SyncFailure;
use App\Planning\Domain\TaskContent;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class SyncedTaskTest extends TestCase
{
    /**
     * @return iterable<string, array{TaskContent}>
     */
    public static function changes(): iterable
    {
        yield 'title' => [new TaskContent('Autre', '2026-11-17', '2026-11-18', 'p1', false)];
        yield 'planned day' => [new TaskContent('Croquis', '2026-11-16', '2026-11-18', 'p1', false)];
        yield 'deadline' => [new TaskContent('Croquis', '2026-11-17', '2026-11-19', 'p1', false)];
        yield 'project' => [new TaskContent('Croquis', '2026-11-17', '2026-11-18', 'p2', false)];
        yield 'done' => [new TaskContent('Croquis', '2026-11-17', '2026-11-18', 'p1', true)];
    }

    #[DataProvider('changes')]
    public function testATaskDiffersOnceAnythingMossyTrunkOwnsChanges(TaskContent $wanted): void
    {
        $task = $this->task();

        self::assertTrue($task->matches(new TaskContent('Croquis', '2026-11-17', '2026-11-18', 'p1', false)));
        self::assertFalse($task->matches($wanted));
    }

    public function testWhatMossyDewShowsIsKeptButNotTheProjectTheTaskWasMovedTo(): void
    {
        $task = $this->task();

        $task->observed(new TaskContent('Renommée', null, null, 'p9', true));

        self::assertSame(['p1', true], [$task->projectId(), $task->isDone()]);
        self::assertTrue($task->matches(new TaskContent('Croquis', '2026-11-17', '2026-11-18', 'p2', true)));

        $task->observed(new TaskContent('Renommée', null, null, 'p9', false));
        self::assertTrue($task->matches(new TaskContent('Renommée', null, null, 'p1', false)));
        $task->movedTo('p2');
        self::assertTrue($task->matches(new TaskContent('Renommée', null, null, 'p2', false)));
    }

    public function testATaskIsKnownByItsReleaseAndStep(): void
    {
        $release = new Ulid();

        self::assertSame($release.':Croquis', SyncedTask::of(MossyDewLink::of(TestWorkspace::get(), new Ulid(), 'sealed'), $release, 'Croquis', 't1', new TaskContent('Croquis', null, null, null, false))->key());
    }

    public function testATaskDeletedThereIsRemembered(): void
    {
        $task = $this->task();
        self::assertFalse($task->isGone());

        $task->vanish();

        self::assertTrue($task->isGone());
    }

    public function testASuccessfulSyncForgetsTheLastFailure(): void
    {
        $link = MossyDewLink::of(TestWorkspace::get(), new Ulid(), 'sealed');
        $link->failed(SyncFailure::Unreachable);
        self::assertSame(SyncFailure::Unreachable, $link->failure());

        $now = new \DateTimeImmutable('2026-11-09 10:00');
        $link->synced($now);

        self::assertSame([null, $now], [$link->failure(), $link->syncedAt()]);
    }

    private function task(): SyncedTask
    {
        return SyncedTask::of(MossyDewLink::of(TestWorkspace::get(), new Ulid(), 'sealed'), new Ulid(), 'Croquis', 't1', new TaskContent('Croquis', '2026-11-17', '2026-11-18', 'p1', false));
    }
}
