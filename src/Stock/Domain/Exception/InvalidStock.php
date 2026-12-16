<?php

declare(strict_types=1);

namespace App\Stock\Domain\Exception;

use App\Shared\Domain\Exception\DomainException;

abstract class InvalidStock extends DomainException
{
}
