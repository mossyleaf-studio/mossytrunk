<?php

declare(strict_types=1);

namespace App\Shared\Domain;

final class UrssafContribution
{
    public const int GOODS_RATE_BASIS_POINTS = 1_280;

    public static function on(Money $turnover): Money
    {
        return $turnover->percentage(self::GOODS_RATE_BASIS_POINTS);
    }
}
