<?php

declare(strict_types=1);

namespace App\Planning\Application\MossyDew\Exception;

use App\Planning\Domain\SyncFailure;
use App\Shared\Domain\Exception\DomainException;

abstract class MossyDewFailure extends DomainException
{
    abstract public function kind(): SyncFailure;
}
