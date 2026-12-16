<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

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
        ['stock_check', 'event_id', 'event', 'CASCADE', 'FK_A09EB0E271F7E88B', 'IDX_A09EB0E271F7E88B'],
        ['discount_condition_target', 'product_id', 'product', 'CASCADE', 'FK_DED870C74584665A', 'IDX_DED870C74584665A'],
        ['discount_condition_target', 'type_id', 'product_type', 'CASCADE', 'FK_DED870C7C54C8C93', 'IDX_DED870C7C54C8C93'],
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
