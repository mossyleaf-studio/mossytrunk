<?php

declare(strict_types=1);

namespace App\Reporting\Application\Dashboard\GetDashboard;

use App\Reporting\Domain\ProductSales;

final readonly class SalesByType
{
    /**
     * @param list<ProductSales>    $sales
     * @param array<string, string> $typeNames
     *
     * @return list<array{name: ?string, quantity: int, sales: int}>
     */
    public static function of(array $sales, array $typeNames): array
    {
        $types = [];
        foreach ($sales as $product) {
            $name = $typeNames[(string) $product->productId] ?? null;
            $key = $name ?? '';
            $types[$key] ??= ['name' => $name, 'quantity' => 0, 'sales' => 0];
            $types[$key]['quantity'] += $product->quantity;
            $types[$key]['sales'] += $product->sales->amount();
        }
        $types = array_values($types);
        usort($types, static fn (array $a, array $b): int => $b['sales'] <=> $a['sales']);

        return $types;
    }
}
