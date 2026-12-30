<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning\Application;

use App\Planning\Application\MossyDew\Exception\MossyDewLinkGone;
use App\Planning\Application\MossyDew\SyncAttempt;
use App\Planning\Application\MossyDew\SyncRecord;
use App\Planning\Domain\MossyDewLink;
use App\Planning\Domain\MossyDewLinkRepository;
use App\Planning\Domain\SyncFailure;
use App\Shared\Application\AtomicChange;
use App\Shared\Application\LoadedAggregates;
use App\Shared\Application\WorkspaceContext;
use App\Tests\Support\TestWorkspace;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Uid\Ulid;

final class SyncAttemptTest extends TestCase
{
    public function testAnUnexpectedErrorIsLoggedAndShownOnTheLink(): void
    {
        $error = new \RuntimeException('boom');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with(self::anything(), ['exception' => $error]);
        $atomic = self::createStub(AtomicChange::class);
        $atomic->method('apply')->willReturnCallback(static fn (callable $change): mixed => $change());
        $workspaces = self::createStub(WorkspaceContext::class);
        $workspaces->method('current')->willReturn(TestWorkspace::get());
        $link = MossyDewLink::of(TestWorkspace::get(), new Ulid(), 'sealed');
        $links = self::createStub(MossyDewLinkRepository::class);
        $links->method('find')->willReturn($link);
        $loaded = $this->createMock(LoadedAggregates::class);
        $loaded->expects(self::once())->method('forget');

        $succeeded = (new SyncAttempt(new SyncRecord($atomic, $workspaces, $links), new MockClock(), $logger, $links, $loaded))($link->id(), static fn () => throw $error);

        self::assertSame([false, SyncFailure::Failed], [$succeeded, $link->failure()]);
    }

    public function testALinkDisconnectedDuringItsStepIsNotAnError(): void
    {
        $link = MossyDewLink::of(TestWorkspace::get(), new Ulid(), 'sealed');
        $links = self::createStub(MossyDewLinkRepository::class);
        $links->method('find')->willReturn($link);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('error');
        $record = new SyncRecord(self::createStub(AtomicChange::class), self::createStub(WorkspaceContext::class), $links);
        $attempt = new SyncAttempt($record, new MockClock(), $logger, $links, self::createStub(LoadedAggregates::class));

        self::assertSame([false, null], [$attempt($link->id(), static fn () => throw new MossyDewLinkGone()), $link->failure()]);
    }

    public function testALinkDisconnectedMeanwhileIsLeftAlone(): void
    {
        $links = self::createStub(MossyDewLinkRepository::class);
        $record = new SyncRecord(self::createStub(AtomicChange::class), self::createStub(WorkspaceContext::class), $links);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('error');
        $attempt = new SyncAttempt($record, new MockClock(), $logger, $links, self::createStub(LoadedAggregates::class));
        $ran = false;

        $succeeded = $attempt(new Ulid(), static function () use (&$ran): void {
            $ran = true;
        });

        self::assertSame([false, false], [$succeeded, $ran]);
    }
}
