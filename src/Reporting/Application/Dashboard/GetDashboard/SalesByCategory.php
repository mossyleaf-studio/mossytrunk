<?php

declare(strict_types=1);

namespace App\Reporting\Application\Dashboard\GetDashboard;

use App\Reporting\Domain\ProductSales;

final readonly class SalesByCategory
{
    /**
     * @param list<ProductSales>    $sales
     * @param array<string, string> $categoryNames
     *
     * @return list<array{name: ?string, quantity: int, sales: int}>
     */
    public static function of(array $sales, array $categoryNames): array
    {
        $categories = [];
        foreach ($sales as $product) {
            $name = $categoryNames[(string) $product->productId] ?? null;
            $key = $name ?? '';
            $categories[$key] ??= ['name' => $name, 'quantity' => 0, 'sales' => 0];
            $categories[$key]['quantity'] += $product->quantity;
            $categories[$key]['sales'] += $product->sales->amount();
        }
        $categories = array_values($categories);
        usort($categories, static fn (array $a, array $b): int => $b['sales'] <=> $a['sales']);

        return $categories;
    }
}
