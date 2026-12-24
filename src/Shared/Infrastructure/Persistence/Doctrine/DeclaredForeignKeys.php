<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\TableEditor;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Doctrine\ORM\Tools\ToolEvents;

#[AsDoctrineListener(event: ToolEvents::postGenerateSchema)]
final class DeclaredForeignKeys
{
    public const array FOREIGN_KEYS = [
        ['release_plan', 'collection_id', 'design_collection', 'CASCADE', 'FK_90ADEB6A514956FD', 'UNIQ_90ADEB6A514956FD'],
        ['release_plan', 'design_id', 'design', 'CASCADE', 'FK_90ADEB6AE41DC9B2', 'UNIQ_90ADEB6AE41DC9B2'],
        ['release_plan', 'event_id', 'event', null, 'FK_90ADEB6A71F7E88B', 'IDX_90ADEB6A71F7E88B'],
        ['commission_plan', 'commission_id', 'commission', 'CASCADE', 'FK_commission_plan_commission', 'UNIQ_98CB9C9F202D1EB2'],
        ['mossydew_link', 'user_id', 'app_user', 'CASCADE', 'FK_mossydew_link_user', 'mossydew_link_user'],
        ['restock', 'supplier_id', 'supplier', null, 'FK_33B621E82ADD6D8C', 'IDX_33B621E82ADD6D8C'],
        ['restock', 'event_id', 'event', null, 'FK_33B621E871F7E88B', 'IDX_33B621E871F7E88B'],
        ['restock', 'supplier_order_id', 'supplier_order', 'SET NULL', 'FK_33B621E81605B9', 'IDX_33B621E81605B9'],
        ['order', 'channel_id', 'sales_channel', 'SET NULL', 'FK_F529939872F5A1AA', 'IDX_F529939872F5A1AA'],
        ['order', 'event_id', 'event', null, 'FK_F529939871F7E88B', 'IDX_F529939871F7E88B'],
        ['product_channel_price', 'channel_id', 'sales_channel', 'CASCADE', 'FK_A70436B372F5A1AA', 'IDX_A70436B372F5A1AA'],
        ['stock_check', 'event_id', 'event', 'CASCADE', 'FK_A09EB0E271F7E88B', 'IDX_A09EB0E271F7E88B'],
        ['design_rendition', 'product_id', 'product', 'CASCADE', 'FK_design_rendition_product', 'design_rendition_product_idx'],
        ['product_stock_setting', 'product_id', 'product', 'CASCADE', 'FK_5C3FB4C94584665A', 'product_stock_setting_product'],
        ['discount_condition_target', 'product_id', 'product', 'CASCADE', 'FK_DED870C74584665A', 'IDX_DED870C74584665A'],
        ['discount_condition_target', 'category_id', 'category', 'CASCADE', 'FK_DED870C712469DE2', 'IDX_DED870C712469DE2'],
        ['discount_condition_target', 'collection_id', 'design_collection', 'CASCADE', 'FK_DED870C7514956FD', 'IDX_DED870C7514956FD'],
    ];

    /** @param list<array{non-empty-string, non-empty-string, non-empty-string, ?string, string, string}> $foreignKeys */
    public function __construct(private readonly array $foreignKeys = self::FOREIGN_KEYS)
    {
    }

    public function __invoke(GenerateSchemaEventArgs $args): void
    {
        $schema = $args->getSchema();

        foreach ($this->foreignKeys as [$table, $column, $references, $onDelete, $name, $index]) {
            if ($schema->hasTable($table) && $schema->hasTable($references)) {
                $schema = $this->declare($schema, $table, $column, $references, $onDelete, $name, $index);
            }
        }

        $args->setSchema($schema);
    }

    /** @param non-empty-string $table */
    private function declare(Schema $schema, string $table, string $column, string $references, ?string $onDelete, string $name, string $index): Schema
    {
        $constraint = new ForeignKeyConstraint(
            [$column],
            $references,
            ['id'],
            $name,
            null === $onDelete ? [] : ['onDelete' => $onDelete],
        );

        $indexed = $schema->getTable($table)->hasIndex($index);

        return $schema->edit()->modifyTableByUnquotedName($table, static function (TableEditor $editor) use ($constraint, $column, $index, $indexed): void {
            $editor->addForeignKeyConstraint($constraint);
            if (!$indexed) {
                $editor->addIndex(new Index($index, [$column]));
            }
        })->create();
    }
}
