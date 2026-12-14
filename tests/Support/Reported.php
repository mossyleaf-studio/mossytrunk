<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Reporting\ReportedProduct;
use App\Domain\Reporting\ReportedStock;
use App\Domain\Shared\Money;
use Symfony\Component\Uid\Ulid;

final class Reported
{
    /**
     * @param list<ReportedStock> $stock
     */
    public static function product(array $stock = [], bool $supply = false, bool $archived = false, int $price = 300): ReportedProduct
    {
        return new ReportedProduct(new Ulid(), 'Sticker Mousse', new Ulid(), 'Sticker', Money::cents($price), $supply, $archived, $stock);
    }

    public static function stock(int $onHand = 10, int $value = 500, string $receivedAt = '2026-07-01', bool $offered = true): ReportedStock
    {
        return new ReportedStock($offered, $onHand, Money::cents($value), new \DateTimeImmutable($receivedAt));
    }
}
