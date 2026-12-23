<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Reporting\Domain\ReportedProduct;
use App\Reporting\Domain\ReportedStock;
use App\Shared\Domain\Money;
use Symfony\Component\Uid\Ulid;

final class Reported
{
    /**
     * @param list<ReportedStock> $stock
     */
    public static function product(array $stock = [], bool $supply = false, bool $archived = false): ReportedProduct
    {
        return new ReportedProduct(new Ulid(), 'Sticker Mousse', new Ulid(), 'Sticker', $supply, $archived, $stock);
    }

    public static function stock(int $onHand = 10, int $value = 500, string $receivedAt = '2026-07-01', bool $offered = true, int $price = 300): ReportedStock
    {
        return new ReportedStock($offered, $onHand, Money::cents($value), new \DateTimeImmutable($receivedAt), Money::cents($price));
    }
}
