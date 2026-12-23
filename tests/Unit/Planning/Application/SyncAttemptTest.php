<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning\Application;

use App\Planning\Application\MossyDew\SyncAttempt;
use App\Planning\Application\MossyDew\SyncRecord;
use App\Planning\Domain\MossyDewLink;
use App\Planning\Domain\SyncFailure;
use App\Shared\Application\AtomicChange;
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

        $succeeded = (new SyncAttempt(new SyncRecord($atomic, $workspaces), new MockClock(), $logger))($link, static fn () => throw $error);

        self::assertSame([false, SyncFailure::Failed], [$succeeded, $link->failure()]);
    }
}
