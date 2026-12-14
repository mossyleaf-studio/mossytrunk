<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Analysis;

use App\Domain\Reporting\ReportedProduct;
use App\Domain\Reporting\ReportedStock;
use App\Domain\Shared\BusinessTime;

final readonly class Arrival
{
    private function __construct(public string $day)
    {
    }

    public static function of(ReportedProduct $product, ?string $firstSale): ?self
    {
        if ($product->isSupply || $product->isArchived) {
            return null;
        }
        $received = array_filter(array_map(static fn (ReportedStock $stock): ?\DateTimeImmutable => $stock->firstReceivedAt, $product->stock));
        $days = array_values(array_map(BusinessTime::day(...), $received));
        if (null !== $firstSale) {
            $days[] = $firstSale;
        }

        return [] === $days ? null : new self(min($days));
    }

    public function isBy(string $day): bool
    {
        return $this->day <= $day;
    }
}
