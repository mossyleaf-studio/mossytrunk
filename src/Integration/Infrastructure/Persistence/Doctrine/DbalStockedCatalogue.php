<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Persistence\Doctrine;

use App\Design\Infrastructure\Persistence\Doctrine\CollectionsByProduct;
use App\Integration\Application\StockedCatalogue;
use App\Integration\Application\StockedCategory;
use App\Integration\Application\StockedCollection;
use App\Integration\Application\StockedItem;
use App\Integration\Application\StockedProduct;
use App\Product\Domain\Category;
use App\Product\Domain\Sku;
use App\Product\Infrastructure\Persistence\Doctrine\CurrentPrices;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\Money;
use App\Shared\Domain\VariantLabel;
use App\Shared\Infrastructure\Persistence\Doctrine\SqlValue;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Ulid;

final readonly class DbalStockedCatalogue implements StockedCatalogue
{
    public function __construct(
        private Connection $connection,
        private WorkspaceContext $workspace,
        private CurrentPrices $prices,
        private CollectionsByProduct $collections,
    ) {
    }

    public function pricedOn(?Ulid $channelId): array
    {
        $stock = $this->stockByProduct();
        $collections = array_map(static fn (array $collection): StockedCollection => new StockedCollection($collection['id'], $collection['name']), $this->collections->all());
        $own = $this->prices->own();
        $onChannel = null === $channelId ? [] : $this->prices->onChannel($channelId);
        $stocked = [];
        foreach ($this->productRows() as $row) {
            $id = self::key($row['id']);
            $key = SqlValue::string($row['id']);
            $headline = SqlValue::int($row['selling_price_cents']);
            $price = static fn (string $format): Money => Money::cents($onChannel[$key][mb_strtolower($format)] ?? $own[$key][mb_strtolower($format)] ?? $own[$key][''] ?? $headline);
            $items = self::items(SqlValue::string($row['reference']), SqlValue::strings($row['variants']), SqlValue::strings($row['category_variants']), SqlValue::strings($row['archived_variants']), SqlValue::strings($row['hidden_variants']), $stock[$id] ?? [], $price);
            if ([] !== $items) {
                $stocked[] = new StockedProduct($id, SqlValue::string($row['reference']), SqlValue::string($row['name']), new StockedCategory(self::key($row['category_id']), SqlValue::string($row['category_name'])), self::displayName($row), self::lowest($items), $items, collection: $collections[$id] ?? null);
            }
        }

        return $stocked;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function productRows(): array
    {
        return $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT p.id, p.reference, p.name, p.variants, t.id AS category_id, t.name AS category_name, t.prefixes_names, t.variants AS category_variants, t.archived_variants, p.archived_variants AS hidden_variants, p.selling_price_cents
                FROM product p
                JOIN category t ON t.id = p.category_id
                WHERE p.workspace_id = :workspace AND p.kind = 'article' AND p.archived_at IS NULL AND t.archived_at IS NULL
                ORDER BY t.name, p.name, p.id
                SQL,
            ['workspace' => $this->workspace->current()->id()->toRfc4122()],
        );
    }

    /**
     * @return array<string, list<array{variant: ?string, onHand: int}>>
     */
    private function stockByProduct(): array
    {
        $byProduct = [];
        foreach ($this->connection->fetchAllAssociative('SELECT product_id, variant, on_hand FROM stock_item WHERE workspace_id = :workspace', ['workspace' => $this->workspace->current()->id()->toRfc4122()]) as $row) {
            $byProduct[self::key($row['product_id'])][] = ['variant' => SqlValue::nullableString($row['variant']), 'onHand' => SqlValue::int($row['on_hand'])];
        }

        return $byProduct;
    }

    /**
     * @param list<string>                               $variants
     * @param list<string>                               $formats
     * @param list<string>                               $archived
     * @param list<string>                               $hidden
     * @param list<array{variant: ?string, onHand: int}> $stock
     * @param \Closure(string): Money                    $price
     *
     * @return non-empty-list<StockedItem>|array{}
     */
    private static function items(string $reference, array $variants, array $formats, array $archived, array $hidden, array $stock, \Closure $price): array
    {
        $offered = [] === $variants ? [null] : VariantLabel::active($variants, $formats, $archived, $hidden);

        return array_map(
            static function (?string $variant) use ($reference, $formats, $stock, $price): StockedItem {
                [$format, $option] = null === $variant ? [null, null] : VariantLabel::split($variant, $formats);

                return new StockedItem($variant, Sku::of($reference, $variant), self::available($stock, $variant), $price($format ?? ''), $format, $option);
            },
            $offered,
        );
    }

    /**
     * @param non-empty-list<StockedItem> $items
     */
    private static function lowest(array $items): Money
    {
        return Money::cents(min(array_map(static fn (StockedItem $item): int => $item->price->amount(), $items)));
    }

    /**
     * @param list<array{variant: ?string, onHand: int}> $stock
     */
    private static function available(array $stock, ?string $variant): int
    {
        $item = array_find($stock, static fn (array $item): bool => VariantLabel::same($item['variant'], $variant));

        return max(0, $item['onHand'] ?? 0);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function displayName(array $row): string
    {
        return Category::productName(SqlValue::string($row['category_name']), SqlValue::bool($row['prefixes_names']), SqlValue::string($row['name']));
    }

    private static function key(mixed $id): string
    {
        return (string) Ulid::fromString(SqlValue::string($id));
    }
}
