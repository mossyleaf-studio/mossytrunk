<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;

final class WriteGuardedConnection extends AbstractConnectionMiddleware
{
    private const string DOCTRINE_SCHEMA_PROBE = 'schema_subscriber_check_';

    public function prepare(string $sql): Statement
    {
        $this->refuseOutsideTransaction($sql);

        return parent::prepare($sql);
    }

    public function query(string $sql): Result
    {
        $this->refuseOutsideTransaction($sql);

        return parent::query($sql);
    }

    public function exec(string $sql): int|string
    {
        $this->refuseOutsideTransaction($sql);

        return parent::exec($sql);
    }

    private function refuseOutsideTransaction(string $sql): void
    {
        $native = $this->getNativeConnection();
        if ($native instanceof \PDO && !$native->inTransaction() && !str_contains($sql, self::DOCTRINE_SCHEMA_PROBE) && 1 === preg_match('/^\s*(?:INSERT|UPDATE|DELETE)\b/i', $sql)) {
            throw new NoTransactionOpen();
        }
    }
}
