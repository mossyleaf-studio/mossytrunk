<?php

declare(strict_types=1);

namespace App\Reporting\Infrastructure\Persistence\Doctrine;

use App\Product\Domain\ProductKind;
use App\Product\Infrastructure\Persistence\Doctrine\CurrentPrices;
use App\Reporting\Application\ReportedProducts;
use App\Reporting\Domain\ReportedProduct;
use App\Reporting\Domain\ReportedStock;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\Money;
use App\Shared\Domain\VariantLabel;
use App\Shared\Infrastructure\Persistence\Doctrine\SqlValue;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineReportedProducts implements ReportedProducts
{
    public function __construct(
        private Connection $connection,
        private WorkspaceContext $workspace,
        private CurrentPrices $prices,
    ) {
    }

    public function articles(): array
    {
        $parameters = ['workspace' => $this->workspace->current()->id()->toRfc4122(), 'article' => ProductKind::Article->value];
        $stocks = $this->stocks($parameters);

        $prices = $this->prices->own();

        return array_map(static fn (array $row): ReportedProduct => self::product($row, $stocks, $prices[SqlValue::string($row['id'])] ?? []), $this->products($parameters));
    }

    /**
     * @param array<string, string> $parameters
     *
     * @return list<array<string, mixed>>
     */
    private function products(array $parameters): array
    {
        return $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT p.id, p.variants, p.selling_price_cents, t.id AS category_id, t.name AS category_name, t.variants AS category_variants,
                    CASE WHEN t.prefixes_names THEN t.name || ' ' || p.name ELSE p.name END AS name,
                    p.archived_at IS NOT NULL OR t.archived_at IS NOT NULL AS archived
                FROM product p
                JOIN category t ON t.id = p.category_id
                WHERE p.workspace_id = :workspace AND p.kind = :article
                ORDER BY t.name, p.name, p.id
                SQL,
            $parameters,
        );
    }

    /**
     * @param array<string, string> $parameters
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function stocks(array $parameters): array
    {
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT i.product_id, i.variant, i.on_hand, MIN(l.received_at) AS first_received_at,
                    COALESCE(SUM(l.total_cost_cents - ROUND(l.total_cost_cents::numeric * (l.quantity - l.remaining) / l.quantity)), 0)::bigint AS remaining_value
                FROM stock_item i
                JOIN product p ON p.id = i.product_id
                LEFT JOIN stock_lot l ON l.item_id = i.id
                WHERE p.workspace_id = :workspace AND p.kind = :article
                GROUP BY i.id
                SQL,
            $parameters,
        );

        $byProduct = [];
        foreach ($rows as $row) {
            $byProduct[SqlValue::string($row['product_id'])][] = $row;
        }

        return $byProduct;
    }

    /**
     * @param array<string, mixed>                      $row
     * @param array<string, list<array<string, mixed>>> $stocks
     * @param array<string, int>                        $prices
     */
    private static function product(array $row, array $stocks, array $prices): ReportedProduct
    {
        $id = SqlValue::string($row['id']);
        $variants = self::labels($row['variants']);
        $formats = self::labels($row['category_variants']);
        $headline = SqlValue::int($row['selling_price_cents']);

        return new ReportedProduct(
            Ulid::fromString($id),
            SqlValue::string($row['name']),
            Ulid::fromString(SqlValue::string($row['category_id'])),
            SqlValue::string($row['category_name']),
            false,
            SqlValue::bool($row['archived']),
            array_map(static function (array $stock) use ($variants, $formats, $prices, $headline): ReportedStock {
                $variant = SqlValue::nullableString($stock['variant']);
                $format = null === $variant ? '' : VariantLabel::split($variant, $formats)[0] ?? '';

                return self::stock($stock, $variants, Money::cents($prices[mb_strtolower($format)] ?? $prices[''] ?? $headline));
            }, $stocks[$id] ?? []),
        );
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string>         $variants
     */
    private static function stock(array $row, array $variants, Money $price): ReportedStock
    {
        $firstReceivedAt = SqlValue::nullableString($row['first_received_at']);

        return new ReportedStock(
            VariantLabel::offers($variants, SqlValue::nullableString($row['variant'])),
            SqlValue::int($row['on_hand']),
            Money::cents(SqlValue::int($row['remaining_value'])),
            null === $firstReceivedAt ? null : new \DateTimeImmutable($firstReceivedAt),
            $price,
        );
    }

    /**
     * @return list<string>
     */
    private static function labels(mixed $json): array
    {
        $decoded = json_decode(SqlValue::string($json), true);

        return array_values(array_filter(\is_array($decoded) ? $decoded : [], \is_string(...)));
    }
}
