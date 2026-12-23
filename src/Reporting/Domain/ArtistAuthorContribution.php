<?php

declare(strict_types=1);

namespace App\Reporting\Domain;

use App\Shared\Domain\Money;

final class ArtistAuthorContribution
{
    public const int CASHED_INCOME_RATE_BASIS_POINTS = 1_217;

    public static function on(Money $commissions): Money
    {
        return $commissions->percentage(self::CASHED_INCOME_RATE_BASIS_POINTS);
    }
}
