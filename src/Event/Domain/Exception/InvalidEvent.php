<?php

declare(strict_types=1);

namespace App\Event\Domain\Exception;

use App\Shared\Domain\Exception\DomainException;

abstract class InvalidEvent extends DomainException
{
}
