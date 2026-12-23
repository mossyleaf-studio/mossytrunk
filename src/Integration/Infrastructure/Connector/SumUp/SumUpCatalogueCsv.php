<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Connector\SumUp;

use App\Integration\Application\CatalogueItem;
use App\Product\Domain\Sku;
use App\Shared\Application\Csv;
use App\Shared\Domain\Money;

final readonly class SumUpCatalogueCsv
{
    private const array COLUMNS = ['Item name', 'Variations', 'Price', 'Tax rate (%)', 'Track inventory?', 'Quantity', 'SKU', 'Description', 'Category'];
    private const string NO_INVENTORY = 'No';

    /**
     * @param list<CatalogueItem> $items
     */
    public function of(array $items): string
    {
        $rows = [self::COLUMNS];
        foreach ($items as $item) {
            array_push($rows, ...$this->rowsOf($item));
        }

        return implode('', array_map($this->line(...), $rows));
    }

    /**
     * @return list<list<string>>
     */
    private function rowsOf(CatalogueItem $item): array
    {
        if ([] === $item->variants) {
            return [[$item->name, '', self::price($item->price), '', self::NO_INVENTORY, '', $item->reference, '', $item->category]];
        }

        return [
            [$item->name, '', '', '', '', '', '', '', $item->category],
            ...array_map(static fn (string $variant): array => ['', $variant, self::price($item->priceOf($variant)), '', self::NO_INVENTORY, '', Sku::of($item->reference, $variant), '', ''], $item->variants),
        ];
    }

    /**
     * @param list<string> $cells
     */
    private function line(array $cells): string
    {
        return Csv::row($cells, ',')."\r\n";
    }

    private static function price(Money $price): string
    {
        return Csv::amount($price, '.');
    }
}
