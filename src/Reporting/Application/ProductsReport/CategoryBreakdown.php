<?php

declare(strict_types=1);

namespace App\Reporting\Application\ProductsReport;

final class CategoryBreakdown
{
    /**
     * @param list<array{categoryId: string, categoryName: string, units: int, revenue: int, margin: int}> $rows
     *
     * @return list<array{id: string, name: string, units: int, revenue: int, margin: int}>
     */
    public static function of(array $rows): array
    {
        $categories = [];
        foreach ($rows as $row) {
            $category = $categories[$row['categoryId']] ?? ['id' => $row['categoryId'], 'name' => $row['categoryName'], 'units' => 0, 'revenue' => 0, 'margin' => 0];
            $category['units'] += $row['units'];
            $category['revenue'] += $row['revenue'];
            $category['margin'] += $row['margin'];
            $categories[$row['categoryId']] = $category;
        }
        usort($categories, static fn (array $a, array $b): int => [$b['margin'], $a['name']] <=> [$a['margin'], $b['name']]);

        return $categories;
    }
}
