<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning\Application;

use App\Planning\Application\MossyDew\RemoteCompletion;
use App\Planning\Domain\MossyDewLink;
use App\Planning\Domain\PlannedStep;
use App\Planning\Domain\Release;
use App\Planning\Domain\ReleaseRepository;
use App\Planning\Domain\SyncedTask;
use App\Planning\Domain\TaskContent;
use App\Shared\Application\Reloading;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

final class RemoteCompletionTest extends TestCase
{
    public function testACompletionTicksTheStepOfAReleaseReadAgain(): void
    {
        $release = self::release();
        $task = self::task($release, 'Croquis');
        $reloading = $this->createMock(Reloading::class);
        $reloading->expects(self::once())->method('reload')->with($release);

        $this->completion($release, $reloading)([[$task, self::done()]]);

        self::assertSame([true, true], [$release->steps()[0]->done, $task->isDone()]);
    }

    public function testACompletedTaskOfARemovedStepOrACancelledReleaseIsOnlyRemembered(): void
    {
        $release = self::release();
        $removed = self::task($release, 'Retiré');
        $cancelled = self::task($release, 'Croquis');

        $this->completion($release, self::createStub(Reloading::class))([[$removed, self::done()]]);
        $this->completion(null, self::createStub(Reloading::class))([[$cancelled, self::done()]]);

        self::assertSame([false, true, true], [$release->steps()[0]->done, $removed->isDone(), $cancelled->isDone()]);
    }

    private function completion(?Release $release, Reloading $reloading): RemoteCompletion
    {
        $releases = self::createStub(ReleaseRepository::class);
        $releases->method('find')->willReturn($release);

        return new RemoteCompletion($releases, $reloading);
    }

    private static function release(): Release
    {
        return Release::ofCollection(TestWorkspace::get(), new Ulid(), new \DateTimeImmutable('2026-11-20'), null, [new PlannedStep('Croquis', 1)]);
    }

    private static function task(Release $release, string $step): SyncedTask
    {
        return SyncedTask::of(MossyDewLink::of(TestWorkspace::get(), new Ulid(), 'sealed'), $release->id(), $step, 't1', new TaskContent($step, null, null, null, false));
    }

    private static function done(): TaskContent
    {
        return new TaskContent('Croquis', null, null, null, true);
    }
}
