<?php

declare(strict_types=1);

namespace App\Discount\Domain\Exception;

use App\Shared\Domain\Exception\DomainException;

abstract class InvalidDiscountRule extends DomainException
{
}
