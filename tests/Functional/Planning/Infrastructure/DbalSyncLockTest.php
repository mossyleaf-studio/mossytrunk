<?php

declare(strict_types=1);

namespace App\Tests\Functional\Planning\Infrastructure;

use App\Planning\Infrastructure\Persistence\Doctrine\DbalSyncLock;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\SeesWorkspaceLock;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalSyncLockTest extends KernelTestCase
{
    use ActsAsUser;
    use SeesWorkspaceLock;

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
}
