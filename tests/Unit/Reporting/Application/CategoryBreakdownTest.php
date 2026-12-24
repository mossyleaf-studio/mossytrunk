<?php

declare(strict_types=1);

namespace App\Tests\Unit\Reporting\Application;

use App\Reporting\Application\ProductsReport\CategoryBreakdown;
use PHPUnit\Framework\TestCase;

final class CategoryBreakdownTest extends TestCase
{
    public function testCategoriesAreSummedAndSortedByMarginThenName(): void
    {
        $row = static fn (string $category, int $units, int $revenue, int $margin): array => ['categoryId' => strtolower($category), 'categoryName' => $category, 'units' => $units, 'revenue' => $revenue, 'margin' => $margin];

        $categories = CategoryBreakdown::of([$row('Sticker', 4, 400, 100), $row('Print', 1, 900, 250), $row('Sticker', 2, 200, 150), $row('Badge', 1, 300, 250), $row('Carte', 9, 900, 300)]);

        self::assertSame(
            [['carte', 'Carte', 9, 900, 300], ['badge', 'Badge', 1, 300, 250], ['print', 'Print', 1, 900, 250], ['sticker', 'Sticker', 6, 600, 250]],
            array_map(array_values(...), $categories),
        );
    }
}
