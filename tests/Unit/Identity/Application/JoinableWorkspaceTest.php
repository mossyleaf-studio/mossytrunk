<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Application\SignIn\JoinableWorkspace;
use App\Identity\Application\SignIn\SignIn;
use App\Identity\Application\Workspace\WorkspaceOpening;
use App\Identity\Domain\Exception\WorkspaceNameTaken;
use App\Identity\Domain\WorkspaceRepository;
use App\Reference\Domain\ReferenceFormatRepository;
use App\Sales\Domain\SalesChannelRepository;
use App\Shared\Application\AtomicChange;
use App\Shared\Application\Translator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class JoinableWorkspaceTest extends TestCase
{
    public function testAnInvitationCannotTakeTheNameOfAnExistingWorkspace(): void
    {
        $workspaces = self::createStub(WorkspaceRepository::class);
        $workspaces->method('nameTaken')->willReturn(true);
        $atomically = self::createStub(AtomicChange::class);
        $atomically->method('apply')->willReturnCallback(static fn (callable $change): mixed => $change());
        $opening = new WorkspaceOpening($workspaces, self::createStub(SalesChannelRepository::class), self::createStub(ReferenceFormatRepository::class), self::createStub(Translator::class), new MockClock());

        $this->expectExceptionObject(new WorkspaceNameTaken('Atelier'));

        new JoinableWorkspace($workspaces, $opening, $atomically)->workspaceFor(new SignIn('account', 'a@b.test', workspace: ' Atelier '), 'a@b.test');
    }
}
