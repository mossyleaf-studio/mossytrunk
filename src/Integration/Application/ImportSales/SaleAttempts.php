<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\ExternalSale;
use App\Shared\Application\IsolatedChange;

final class SaleAttempts
{
    /** @var array<string, RefusedSale> */
    private array $refused = [];

    public function __construct(private readonly IsolatedChange $isolated)
    {
    }

    /**
     * @param list<ExternalSale> $sales
     * @param callable(): void   $change
     */
    public function attempt(array $sales, callable $change): bool
    {
        $refusal = $this->isolated->attempt($change);
        if (null === $refusal) {
            return true;
        }
        foreach ($sales as $sale) {
            $this->refused[$sale->id] = new RefusedSale($sale, $refusal);
        }

        return false;
    }

    /**
     * @return list<RefusedSale>
     */
    public function refused(): array
    {
        $refused = array_values($this->refused);
        usort($refused, static fn (RefusedSale $a, RefusedSale $b): int => $a->placedAt <=> $b->placedAt);

        return $refused;
    }
}
