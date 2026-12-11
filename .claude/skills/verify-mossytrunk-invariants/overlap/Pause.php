<?php

declare(strict_types=1);

namespace MossytrunkInvariants\Overlap;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractStatementMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;

final class Pause implements Middleware
{
    public static ?\Closure $before = null;

    public function wrap(Driver $driver): Driver
    {
        return new class($driver) extends AbstractDriverMiddleware {
            public function connect(array $params): Connection
            {
                return Pause::watch(parent::connect($params));
            }
        };
    }

    public static function watch(Connection $connection): Connection
    {
        return new class($connection) extends AbstractConnectionMiddleware {
            public function prepare(string $sql): Statement
            {
                return Pause::watchStatement(parent::prepare($sql));
            }

            public function query(string $sql): Result
            {
                Pause::reached();

                return parent::query($sql);
            }

            public function exec(string $sql): int|string
            {
                Pause::reached();

                return parent::exec($sql);
            }

            public function beginTransaction(): void
            {
                Pause::reached();
                parent::beginTransaction();
            }
        };
    }

    public static function watchStatement(Statement $statement): Statement
    {
        return new class($statement) extends AbstractStatementMiddleware {
            public function execute(): Result
            {
                Pause::reached();

                return parent::execute();
            }
        };
    }

    public static function reached(): void
    {
        if (null !== self::$before) {
            (self::$before)();
        }
    }
}
