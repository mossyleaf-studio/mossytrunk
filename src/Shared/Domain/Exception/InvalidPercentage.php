<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

final class InvalidPercentage extends DomainException
{
    public function __construct()
    {
        parent::__construct('discount.invalid_percentage');
    }
}
