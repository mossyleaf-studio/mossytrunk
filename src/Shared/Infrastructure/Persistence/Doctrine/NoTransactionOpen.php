<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine;

final class NoTransactionOpen extends \LogicException
{
    public function __construct()
    {
        parent::__construct('No database transaction is open: writes are saved inside the request or command transaction, or an AtomicChange.');
    }
}
