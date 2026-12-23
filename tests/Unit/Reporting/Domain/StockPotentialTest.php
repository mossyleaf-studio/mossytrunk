<?php

declare(strict_types=1);

namespace App\Tests\Unit\Reporting\Domain;

use App\Reporting\Domain\StockPotential;
use App\Shared\Domain\ContributionRates;
use App\Tests\Support\Reported;
use PHPUnit\Framework\TestCase;

final class StockPotentialTest extends TestCase
{
    public function testTheStockLeftIsWorthItsSellingPriceLessUrssafAndWhatItCost(): void
    {
        $print = Reported::product([Reported::stock(4, 1_200, price: 1_500), Reported::stock(-2, 0, price: 1_500)]);

        $potential = StockPotential::of($print);

        self::assertSame(['units' => 4, 'turnover' => 6_000, 'stockCost' => 1_200, 'urssaf' => 768, 'revenue' => 4_032], $potential->toArray(ContributionRates::standard()));
    }

    public function testSuppliesAndForgottenVariantsAreNotForSale(): void
    {
        $sleeve = Reported::product([Reported::stock(50, 500)], supply: true);
        $tote = Reported::product([Reported::stock(2, 1_000, offered: false, price: 1_500)]);

        self::assertSame(0, StockPotential::of($sleeve)->units);
        self::assertSame(0, StockPotential::of($tote)->units);
    }
}
