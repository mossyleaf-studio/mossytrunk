<?php

declare(strict_types=1);

namespace App\Integration\Domain\Exception;

use App\Shared\Domain\Exception\DomainException;

abstract class InvalidExternalItem extends DomainException
{
}
