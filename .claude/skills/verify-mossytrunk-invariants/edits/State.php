<?php

declare(strict_types=1);

namespace MossytrunkInvariants\Edits;

use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Ulid;

final class State
{
    private const string SEPARATOR = ' · ';

    /**
     * @param array<string, array{category: string, formats: list<string>, labels: list<string>, headline: int, name: string}> $products
     * @param array<string, list<string>>                                                                                      $categories
     * @param array<string, list<?string>>                                                                                     $rows
     * @param array<string, array<string, int>>                                                                                $stock
     * @param array<string, array<string, list<array{string, int}>>>                                                           $history
     * @param array<string, array<string, array<string, int>>>                                                                 $channels
     */
    private function __construct(
        public array $products,
        public array $categories,
        public array $rows,
        public array $stock,
        public array $history,
        public array $channels,
    ) {
    }

    public static function read(Connection $connection, Shop $shop): self
    {
        $categories = [];
        foreach ($connection->fetchAllAssociative('SELECT id, variants FROM category') as $row) {
            $categories[(string) Ulid::fromString($row['id'])] = json_decode($row['variants'], true);
        }
        $names = [];
        foreach ($shop->products as $name => $id) {
            $names[Shop::uuid($id)] = $name;
        }
        $products = $rows = $stock = $history = $channels = [];
        foreach ($connection->fetchAllAssociative('SELECT id, name, category_id, variants, selling_price_cents FROM product') as $row) {
            $product = $names[$row['id']];
            $category = (string) Ulid::fromString($row['category_id']);
            $products[$product] = ['category' => $category, 'formats' => $categories[$category], 'labels' => json_decode($row['variants'], true), 'headline' => $row['selling_price_cents'], 'name' => $row['name']];
            $rows[$product] = [];
            $stock[$product] = $history[$product] = $channels[$product] = [];
        }
        foreach ($connection->fetchAllAssociative('SELECT product_id, variant, on_hand FROM stock_item ORDER BY id') as $row) {
            $product = $names[$row['product_id']];
            $rows[$product][] = $row['variant'];
            $key = self::key($row['variant']);
            $stock[$product][$key] = ($stock[$product][$key] ?? 0) + $row['on_hand'];
        }
        foreach ($connection->fetchAllAssociative('SELECT product_id, format, since, price_cents FROM product_selling_price ORDER BY since, id') as $row) {
            $history[$names[$row['product_id']]][self::key($row['format'])][] = [$row['since'], $row['price_cents']];
        }
        foreach ($connection->fetchAllAssociative('SELECT product_id, format, channel_id, price_cents FROM product_channel_price ORDER BY format, channel_id') as $row) {
            $channels[$names[$row['product_id']]][self::key($row['format'])][$row['channel_id']] = $row['price_cents'];
        }
        ksort($products);

        return new self($products, $categories, $rows, $stock, $history, $channels);
    }

    public static function key(?string $label): string
    {
        return mb_strtolower($label ?? '');
    }

    /**
     * @param list<string> $formats
     *
     * @return array{?string, ?string}
     */
    public static function split(string $label, array $formats): array
    {
        $label = mb_strtolower($label);
        if (str_contains($label, self::SEPARATOR)) {
            return explode(self::SEPARATOR, $label, 2);
        }

        return \in_array($label, array_map(mb_strtolower(...), $formats), true) ? [$label, null] : [null, $label];
    }

    /**
     * @param list<string> $labels
     * @param list<string> $formats
     * @param 0|1          $side
     *
     * @return list<string>
     */
    public static function parts(array $labels, array $formats, int $side): array
    {
        $parts = array_map(static fn (string $label): ?string => self::split($label, $formats)[$side], $labels);

        return array_values(array_unique(array_filter($parts, is_string(...))));
    }
}
