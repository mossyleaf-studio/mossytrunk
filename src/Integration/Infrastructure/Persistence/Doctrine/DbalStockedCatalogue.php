<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Persistence\Doctrine;

use App\Integration\Application\StockedCatalogue;
use App\Integration\Application\StockedCategory;
use App\Integration\Application\StockedCollection;
use App\Integration\Application\StockedItem;
use App\Integration\Application\StockedProduct;
use App\Product\Domain\Sku;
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
    ) {
    }

    public function pricedOn(?Ulid $channelId): array
    {
        $stock = $this->stockByProduct();
        $collections = $this->collectionsByProduct();
        $stocked = [];
        foreach ($this->productRows($channelId) as $row) {
            $id = self::key($row['id']);
            $items = self::items(SqlValue::string($row['reference']), self::labels($row['variants']), self::labels($row['category_variants']), self::labels($row['archived_variants']), $stock[$id] ?? []);
            if ([] !== $items) {
                $stocked[] = new StockedProduct($id, SqlValue::string($row['reference']), SqlValue::string($row['name']), new StockedCategory(self::key($row['category_id']), SqlValue::string($row['category_name'])), self::displayName($row), Money::cents(SqlValue::int($row['price_cents'])), $items, collection: $collections[$id] ?? null);
            }
        }

        return $stocked;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function productRows(?Ulid $channelId): array
    {
        return $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT p.id, p.reference, p.name, p.variants, t.id AS category_id, t.name AS category_name, t.prefixes_names, t.variants AS category_variants, t.archived_variants,
                       COALESCE(cp.price_cents, p.selling_price_cents) AS price_cents
                FROM product p
                JOIN category t ON t.id = p.category_id
                LEFT JOIN product_channel_price cp ON cp.product_id = p.id AND cp.channel_id = CAST(:channel AS uuid)
                WHERE p.workspace_id = :workspace AND p.kind = 'article' AND p.archived_at IS NULL AND t.archived_at IS NULL
                ORDER BY t.name, p.name, p.id
                SQL,
            ['workspace' => $this->workspace->current()->id()->toRfc4122(), 'channel' => $channelId?->toRfc4122()],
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
     * @return array<string, StockedCollection>
     */
    private function collectionsByProduct(): array
    {
        $byProduct = [];
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT x.product_id, c.id, c.name
                FROM design d
                JOIN design_rendition x ON x.design_id = d.id
                JOIN design_collection c ON c.id = d.collection_id
                WHERE d.workspace_id = :workspace AND c.workspace_id = :workspace AND x.product_id IS NOT NULL
                SQL,
            ['workspace' => $this->workspace->current()->id()->toRfc4122()],
        );
        foreach ($rows as $row) {
            $byProduct[self::key($row['product_id'])] = new StockedCollection(self::key($row['id']), SqlValue::string($row['name']));
        }

        return $byProduct;
    }

    /**
     * @param list<string>                               $variants
     * @param list<string>                               $formats
     * @param list<string>                               $archived
     * @param list<array{variant: ?string, onHand: int}> $stock
     *
     * @return list<StockedItem>
     */
    private static function items(string $reference, array $variants, array $formats, array $archived, array $stock): array
    {
        $active = array_values(array_filter($variants, static fn (string $label): bool => !array_any($archived, static fn (string $format): bool => VariantLabel::hasFormat($label, $format))));
        $offered = [] === $variants ? [null] : $active;

        return array_map(
            static function (?string $variant) use ($reference, $formats, $stock): StockedItem {
                [$format, $option] = null === $variant ? [null, null] : VariantLabel::split($variant, $formats);

                return new StockedItem($variant, Sku::of($reference, $variant), self::available($stock, $variant), $format, $option);
            },
            $offered,
        );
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
        $name = SqlValue::string($row['name']);

        return SqlValue::bool($row['prefixes_names']) ? \sprintf('%s %s', SqlValue::string($row['category_name']), $name) : $name;
    }

    /**
     * @return list<string>
     */
    private static function labels(mixed $json): array
    {
        $labels = \is_string($json) ? json_decode($json, true) : [];

        return \is_array($labels) ? array_values(array_filter($labels, is_string(...))) : [];
    }

    private static function key(mixed $id): string
    {
        return (string) Ulid::fromString(SqlValue::string($id));
    }
}
