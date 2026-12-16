<?php

declare(strict_types=1);

namespace App\Purchasing\Domain\Exception;

use App\Shared\Domain\Exception\DomainException;

abstract class InvalidPurchase extends DomainException
{
}
