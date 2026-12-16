<?php

declare(strict_types=1);

namespace App\Sales\Domain\Exception;

use App\Shared\Domain\Exception\DomainException;

abstract class InvalidSalesChannel extends DomainException
{
}
