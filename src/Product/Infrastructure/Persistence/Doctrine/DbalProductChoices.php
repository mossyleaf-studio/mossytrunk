<?php

declare(strict_types=1);

namespace App\Product\Infrastructure\Persistence\Doctrine;

use App\Design\Infrastructure\Persistence\Doctrine\CollectionsByProduct;
use App\Product\Application\ListProductChoices\ProductChoice;
use App\Product\Application\ListProductChoices\ProductChoices;
use App\Product\Domain\Category;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\VariantLabel;
use App\Shared\Infrastructure\Persistence\Doctrine\SqlValue;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Ulid;

final readonly class DbalProductChoices implements ProductChoices
{
    public function __construct(
        private Connection $connection,
        private WorkspaceContext $workspace,
        private CurrentPrices $prices,
        private CollectionsByProduct $collections,
    ) {
    }

    public function list(): array
    {
        $collections = $this->collections->all();
        $current = $this->prices->own();
        $onChannels = $this->prices->onEveryChannel();
        $history = $this->historyByProduct();

        return array_map(function (array $row) use ($collections, $current, $onChannels, $history): ProductChoice {
            $key = SqlValue::string($row['id']);
            $id = (string) Ulid::fromString($key);

            return $this->choice($row, $id, $collections[$id] ?? null, $current[$key] ?? [], $onChannels[$key] ?? [], $history[$key] ?? []);
        }, $this->productRows());
    }

    /**
     * @param array<string, mixed>                                       $row
     * @param array{id: string, name: string}|null                       $collection
     * @param array<string, int>                                         $current
     * @param array<string, array<string, int>>                          $onChannels
     * @param list<array{format: ?string, price: int, sinceDay: string}> $history
     */
    private function choice(array $row, string $id, ?array $collection, array $current, array $onChannels, array $history): ProductChoice
    {
        $variants = SqlValue::strings($row['variants']);
        $categoryVariants = SqlValue::strings($row['category_variants']);
        $headline = SqlValue::int($row['selling_price_cents']);
        $formats = array_map(static fn (string $format): array => [
            'name' => $format,
            'price' => $current[mb_strtolower($format)] ?? $current[''] ?? $headline,
            'channelPrices' => $onChannels[mb_strtolower($format)] ?? [],
        ], VariantLabel::formatsOf($variants, $categoryVariants));

        return new ProductChoice(
            $id,
            SqlValue::string($row['reference']),
            Category::productName(SqlValue::string($row['category_name']), SqlValue::bool($row['prefixes_names']), SqlValue::string($row['name'])),
            (string) Ulid::fromString(SqlValue::string($row['category_id'])),
            SqlValue::string($row['category_name']),
            SqlValue::string($row['kind']),
            SqlValue::bool($row['archived']),
            $variants,
            VariantLabel::active($variants, $categoryVariants, SqlValue::strings($row['archived_formats']), SqlValue::strings($row['hidden_options'])),
            $collection['id'] ?? null,
            $collection['name'] ?? null,
            $headline,
            $onChannels[''] ?? [],
            $formats,
            $history,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function productRows(): array
    {
        return $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT p.id, p.reference, p.name, p.kind, p.variants, p.archived_variants AS hidden_options, p.selling_price_cents,
                    p.archived_at IS NOT NULL OR t.archived_at IS NOT NULL AS archived,
                    t.id AS category_id, t.name AS category_name, t.prefixes_names, t.variants AS category_variants, t.archived_variants AS archived_formats
                FROM product p
                JOIN category t ON t.id = p.category_id
                WHERE p.workspace_id = :workspace
                ORDER BY t.name, p.name, p.id
                SQL,
            ['workspace' => $this->workspace->current()->id()->toRfc4122()],
        );
    }

    /**
     * @return array<string, list<array{format: ?string, price: int, sinceDay: string}>>
     */
    private function historyByProduct(): array
    {
        $byProduct = [];
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT h.product_id, h.format, h.price_cents, h.since
                FROM product_selling_price h
                JOIN product p ON p.id = h.product_id
                WHERE p.workspace_id = :workspace
                ORDER BY h.since, h.id
                SQL,
            ['workspace' => $this->workspace->current()->id()->toRfc4122()],
        );
        foreach ($rows as $row) {
            $format = SqlValue::string($row['format']);
            $byProduct[SqlValue::string($row['product_id'])][] = [
                'format' => '' === $format ? null : $format,
                'price' => SqlValue::int($row['price_cents']),
                'sinceDay' => BusinessTime::day(new \DateTimeImmutable(SqlValue::string($row['since']))),
            ];
        }

        return $byProduct;
    }
}
