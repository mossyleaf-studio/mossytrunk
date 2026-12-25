<?php

declare(strict_types=1);

namespace App\Product\Infrastructure\Persistence\Doctrine;

use App\Product\Application\Variants\VariantRelabelling;
use App\Product\Domain\Exception\VariantLabelTooLong;
use App\Shared\Domain\VariantLabel;
use App\Shared\Domain\VariantSide;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineVariantRelabelling implements VariantRelabelling
{
    public const array TABLES = ['stock_item', 'order_line', 'supplier_order_line', 'stock_check_line', 'external_item_component', 'order_supply'];

    private const string FORMAT_MATCHES = '(LOWER(%1$s) = LOWER(:from) OR starts_with(LOWER(%1$s), LOWER(:prefix)))';

    private const string FORMAT_RENAMED = 'CAST(:to AS text) || substr(%1$s, char_length(CAST(:from AS text)) + 1)';

    private const string COMBINED_OPTION_MATCHES = 'right(LOWER(%1$s), char_length(CAST(:suffix AS text))) = LOWER(:suffix)';

    private const string OPTION_MATCHES = '(LOWER(%1$s) = LOWER(:from) OR '.self::COMBINED_OPTION_MATCHES.')';

    private const string OPTION_RENAMED = 'left(%1$s, char_length(%1$s) - char_length(CAST(:from AS text))) || CAST(:to AS text)';

    private const string EXACT_MATCHES = 'LOWER(%1$s) IS NOT DISTINCT FROM LOWER(CAST(:from AS text))';

    private const string EXACT_RENAMED = 'CAST(:to AS text)';

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function relabel(array $productIds, string $from, string $to, VariantSide $side): void
    {
        if ([] === $productIds) {
            return;
        }
        $labels = ['from' => $from, 'to' => $to];
        match ($side) {
            VariantSide::Format => $this->apply($productIds, [...$labels, 'prefix' => VariantLabel::formatPrefix($from)], self::FORMAT_MATCHES, self::FORMAT_RENAMED),
            VariantSide::Option => $this->apply($productIds, [...$labels, 'suffix' => VariantLabel::optionSuffix($from)], self::OPTION_MATCHES, self::OPTION_RENAMED),
        };
    }

    public function relabelCombinedOption(array $productIds, string $from, string $to): void
    {
        if ([] !== $productIds) {
            $this->apply($productIds, ['from' => $from, 'to' => $to, 'suffix' => VariantLabel::optionSuffix($from)], self::COMBINED_OPTION_MATCHES, self::OPTION_RENAMED);
        }
    }

    public function move(array $productIds, ?string $from, string $to): void
    {
        $this->apply($productIds, ['from' => $from, 'to' => $to], self::EXACT_MATCHES, self::EXACT_RENAMED);
    }

    /**
     * @param non-empty-list<Ulid>   $productIds
     * @param array<string, ?string> $labels
     */
    private function apply(array $productIds, array $labels, string $matches, string $renamed): void
    {
        $parameters = [...$labels, 'products' => array_map(static fn (Ulid $id): string => $id->toRfc4122(), $productIds)];
        $coveredParameters = [...$labels, 'coveredProducts' => array_map(static fn (Ulid $id): string => (string) $id, $productIds)];
        $connection = $this->entityManager->getConnection();
        foreach (self::TABLES as $table) {
            if (false !== $connection->fetchOne(
                \sprintf('SELECT 1 FROM %s WHERE product_id IN (:products) AND %s AND char_length(%s) > %d LIMIT 1', $table, \sprintf($matches, 'variant'), \sprintf($renamed, 'variant'), VariantLabel::MAX_LABEL_LENGTH),
                $parameters,
                ['products' => ArrayParameterType::STRING],
            )) {
                throw new VariantLabelTooLong();
            }
            $connection->executeStatement(
                \sprintf('UPDATE %s SET variant = %s WHERE product_id IN (:products) AND %s', $table, \sprintf($renamed, 'variant'), \sprintf($matches, 'variant')),
                $parameters,
                ['products' => ArrayParameterType::STRING],
            );
        }
        foreach ([['order_line', 'takings', 'item,'], ['order_supply', 'takings', 'item,'], ['stock_check_line', 'moves', '']] as [$table, $column, $path]) {
            $connection->executeStatement($this->relabelStoredItems($table, $column, $path, $matches, $renamed), $parameters, ['products' => ArrayParameterType::STRING]);
        }
        $connection->executeStatement($this->relabelCoveredUnits($matches, $renamed), $coveredParameters, ['coveredProducts' => ArrayParameterType::STRING]);
    }

    private function relabelStoredItems(string $table, string $column, string $path, string $matches, string $renamed): string
    {
        $variant = \sprintf("e #>> '{%svariant}'", $path);
        $stored = \sprintf("e #>> '{%sproductId}' IN (:products) AND %s", $path, \sprintf($matches, $variant));

        return \sprintf(<<<'SQL'
            UPDATE %1$s SET %2$s = (
                SELECT jsonb_agg(CASE WHEN %3$s THEN jsonb_set(e, '{%4$svariant}', to_jsonb(%5$s)) ELSE e END ORDER BY item.position)
                FROM jsonb_array_elements(%2$s) WITH ORDINALITY AS item(e, position)
            )
            WHERE EXISTS (SELECT 1 FROM jsonb_array_elements(%2$s) AS item(e) WHERE %3$s)
            SQL, $table, $column, $stored, $path, \sprintf($renamed, $variant));
    }

    private function relabelCoveredUnits(string $matches, string $renamed): string
    {
        $covered = \sprintf("c->>'productId' IN (:coveredProducts) AND %s", \sprintf($matches, "c->>'variant'"));

        return \sprintf(<<<'SQL'
            UPDATE "order" SET applied_discounts = (
                SELECT jsonb_agg(
                    CASE WHEN d -> 'covers' IS NOT NULL THEN jsonb_set(d, '{covers}', (
                        SELECT jsonb_agg(CASE WHEN %1$s THEN jsonb_set(c, '{variant}', to_jsonb(%2$s)) ELSE c END ORDER BY cover.position)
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
            SQL, $covered, \sprintf($renamed, "c->>'variant'"));
    }
}
