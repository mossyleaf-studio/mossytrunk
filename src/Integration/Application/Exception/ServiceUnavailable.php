<?php

declare(strict_types=1);

namespace App\Integration\Application\Exception;

use App\Shared\Domain\Exception\DomainException;

abstract class ServiceUnavailable extends DomainException
{
}
