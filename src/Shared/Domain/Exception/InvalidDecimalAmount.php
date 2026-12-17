<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

final class InvalidDecimalAmount extends InvalidMoney
{
    public function __construct(string $amount)
    {
        parent::__construct('shared.invalid_decimal_amount', ['amount' => $amount]);
    }
}
