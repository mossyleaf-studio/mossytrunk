<?php

declare(strict_types=1);

namespace App\Tests\Support\Concurrency;

use Doctrine\ORM\Event\OnFlushEventArgs;

final class Barrier
{
    public static bool $sawWaiter = false;
    private static bool $passed = false;

    public function onFlush(OnFlushEventArgs $args): void
    {
        $directory = getenv('CONCURRENCY_BARRIER_DIR');
        $name = getenv('CONCURRENCY_BARRIER_NAME');
        if (false === $directory || false === $name || self::$passed) {
            return;
        }
        self::$passed = true;
        touch($directory.'/'.$name);
        $connection = $args->getObjectManager()->getConnection();
        for ($deadline = microtime(true) + 120; microtime(true) < $deadline; usleep(10_000)) {
            if (2 <= \count(glob($directory.'/*') ?: [])) {
                return;
            }
            $waiting = $connection->fetchOne("SELECT count(*) FROM pg_locks WHERE locktype = 'advisory' AND NOT granted AND database = (SELECT oid FROM pg_database WHERE datname = current_database())");
            if (is_numeric($waiting) && $waiting > 0) {
                self::$sawWaiter = true;

                return;
            }
        }

        throw new \RuntimeException('The other request never reached its write nor waited for the workspace lock.');
    }
}
