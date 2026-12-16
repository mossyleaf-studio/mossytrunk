<?php

declare(strict_types=1);

namespace App\Product\Domain\Exception;

use App\Shared\Domain\Exception\DomainException;

abstract class InvalidProduct extends DomainException
{
}
