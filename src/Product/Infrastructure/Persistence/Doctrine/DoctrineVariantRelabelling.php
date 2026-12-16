<?php

declare(strict_types=1);

namespace App\Product\Infrastructure\Persistence\Doctrine;

use App\Product\Application\Variants\VariantRelabelling;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineVariantRelabelling implements VariantRelabelling
{
    public const array TABLES = ['stock_item', 'order_line', 'supplier_order_line', 'stock_check_line', 'external_item_component', 'order_supply'];

    private const string COVERED_VARIANT = "c->>'productId' IN (:coveredProducts) AND LOWER(c->>'variant') = LOWER(:from)";

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function relabel(array $productIds, string $from, string $to): void
    {
        if ([] === $productIds) {
            return;
        }

        $parameters = ['to' => $to, 'from' => $from, 'products' => array_map(static fn (Ulid $id): string => $id->toRfc4122(), $productIds)];
        $coveredParameters = ['to' => $to, 'from' => $from, 'coveredProducts' => array_map(static fn (Ulid $id): string => (string) $id, $productIds)];
        $connection = $this->entityManager->getConnection();
        foreach (self::TABLES as $table) {
            $connection->executeStatement(
                \sprintf('UPDATE %s SET variant = :to WHERE product_id IN (:products) AND LOWER(variant) = LOWER(:from)', $table),
                $parameters,
                ['products' => ArrayParameterType::STRING],
            );
        }
        $connection->executeStatement($this->relabelCoveredUnits(), $coveredParameters, ['coveredProducts' => ArrayParameterType::STRING]);
    }

    private function relabelCoveredUnits(): string
    {
        return \sprintf(<<<'SQL'
            UPDATE "order" SET applied_discounts = (
                SELECT jsonb_agg(
                    CASE WHEN d -> 'covers' IS NOT NULL THEN jsonb_set(d, '{covers}', (
                        SELECT jsonb_agg(CASE WHEN %1$s THEN jsonb_set(c, '{variant}', to_jsonb(CAST(:to AS text))) ELSE c END ORDER BY cover.position)
                        FROM jsonb_array_elements(d -> 'covers') WITH ORDINALITY AS cover(c, position)
                    )) ELSE d END
                    ORDER BY discount.position
                )
                FROM jsonb_array_elements(applied_discounts) WITH ORDINALITY AS discount(d, position)
            )
            WHERE EXISTS (
                SELECT 1
                FROM jsonb_array_elements(applied_discounts) AS discount(d),
                     jsonb_array_elements(d -> 'covers') AS cover(c)
                WHERE %1$s
            )
            SQL, self::COVERED_VARIANT);
    }
}
