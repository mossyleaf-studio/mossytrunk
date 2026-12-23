<?php

declare(strict_types=1);

namespace App\Tests\Functional\Planning\Infrastructure;

use App\Planning\Domain\PlannedStep;
use App\Planning\Infrastructure\Persistence\Doctrine\DbalSyncLock;
use App\Tests\Support\SeesWorkspaceLock;
use App\Tests\Support\SyncsMossyDew;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalSyncLockTest extends KernelTestCase
{
    use SeesWorkspaceLock;
    use SyncsMossyDew;

    private const string TRY_LOCK = 'SELECT pg_try_advisory_lock(hashtextextended(?, 0))';

    public function testOneSyncRunsAndOnlyOneWaitsForEachWorkspace(): void
    {
        $workspace = self::actAsMemberOf()->workspace()->id()->toRfc4122();
        $lock = self::getContainer()->get(DbalSyncLock::class);
        $elsewhere = self::anotherSession();
        $waiting = \sprintf('mossydew waiting %s', $workspace);
        $running = \sprintf('mossydew running %s', $workspace);

        self::assertTrue($elsewhere->fetchOne(self::TRY_LOCK, [$waiting]));
        self::assertFalse($lock->acquire());
        $elsewhere->executeQuery('SELECT pg_advisory_unlock_all()');

        self::assertTrue($lock->acquire());
        self::assertTrue($elsewhere->fetchOne(self::TRY_LOCK, [$waiting]));
        self::assertFalse($elsewhere->fetchOne(self::TRY_LOCK, [$running]));

        $lock->release();
        self::assertTrue($elsewhere->fetchOne(self::TRY_LOCK, [$running]));
        $elsewhere->close();
    }

    public function testASyncGivesUpWhenOneAlreadyWaits(): void
    {
        $user = self::actAsMemberOf();
        self::linkMossyDew($user, 'mdp_alice');
        self::releaseOfCollection('Forêt', '2099-06-10', null, [new PlannedStep('Croquis', 1)]);
        $elsewhere = self::anotherSession();
        $elsewhere->fetchOne(self::TRY_LOCK, [\sprintf('mossydew waiting %s', $user->workspace()->id()->toRfc4122())]);

        self::sync();

        self::assertSame([], self::remoteTasks('mdp_alice'));
        $elsewhere->close();
    }
}
