<?php

declare(strict_types=1);

namespace App\Tests\Functional\Product\Infrastructure\Persistence;

use App\Product\Infrastructure\Persistence\Doctrine\DoctrineVariantRelabelling;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineVariantRelabellingSchemaTest extends KernelTestCase
{
    private const array VARIANT_COLUMNS_RELABELLED_ELSEWHERE = ['discount_condition_target'];

    private const array JSON_COLUMNS_RELABELLED = ['order.applied_discounts', 'order_line.takings', 'order_supply.takings', 'stock_check_line.moves'];

    private const array JSON_COLUMNS_WITHOUT_A_VARIANT_OF_AN_ORDERED_ITEM = [
        'design.archived_variants',
        'design.variants',
        'design_rendition.adaptations',
        'design_rendition.done_adaptations',
        'design_rendition.variants',
        'format.adaptations',
        'format.variants',
        'order.channel_charges',
        'order.channel_rates',
        'planning_settings.steps',
        'product.archived_variants',
        'product.variants',
        'category.archived_variants',
        'category.variants',
        'release_plan.steps',
        'service_connection.settings',
    ];

    public function testEveryTableWithAVariantColumnIsRelabelled(): void
    {
        $tables = [];
        foreach (self::getContainer()->get(EntityManagerInterface::class)->getMetadataFactory()->getAllMetadata() as $metadata) {
            if (\in_array('variant', $metadata->getColumnNames(), true)) {
                $tables[] = trim($metadata->getTableName(), '`"');
            }
        }

        self::assertEqualsCanonicalizing(
            [...DoctrineVariantRelabelling::TABLES, ...self::VARIANT_COLUMNS_RELABELLED_ELSEWHERE],
            array_values(array_unique($tables)),
        );
    }

    public function testEveryJsonColumnIsClassified(): void
    {
        $columns = self::getContainer()->get(Connection::class)->fetchFirstColumn(
            "SELECT table_name || '.' || column_name FROM information_schema.columns WHERE table_schema = current_schema() AND data_type IN ('json', 'jsonb')",
        );

        self::assertEqualsCanonicalizing(
            [...self::JSON_COLUMNS_RELABELLED, ...self::JSON_COLUMNS_WITHOUT_A_VARIANT_OF_AN_ORDERED_ITEM],
            $columns,
        );
    }
}
