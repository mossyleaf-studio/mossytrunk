<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;

trait SeesWorkspaceLock
{
    private static function anotherSession(): Connection
    {
        $params = self::getContainer()->get(Connection::class)->getParams();
        $text = static fn (string $key): string => \is_scalar($params[$key] ?? null) ? (string) $params[$key] : '';

        return DriverManager::getConnection([
            'driver' => 'pdo_pgsql',
            'host' => $text('host'),
            'port' => (int) $text('port'),
            'user' => $text('user'),
            'password' => $text('password'),
            'dbname' => $text('dbname'),
        ]);
    }

    private static function anotherSessionCanTake(string $workspace): bool
    {
        $other = self::anotherSession();
        $other->beginTransaction();
        $taken = $other->fetchOne('SELECT pg_try_advisory_xact_lock(hashtextextended(?, 0))', [$workspace]);
        $other->rollBack();
        $other->close();

        return true === $taken || 't' === $taken;
    }
}
