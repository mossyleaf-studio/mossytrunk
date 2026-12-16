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
        ['order', 'channel_id', 'sales_channel', 'SET NULL', 'FK_F529939872F5A1AA', 'IDX_F529939872F5A1AA'],
        ['product_channel_price', 'channel_id', 'sales_channel', 'CASCADE', 'FK_A70436B372F5A1AA', 'IDX_A70436B372F5A1AA'],
        ['stock_check', 'event_id', 'event', 'CASCADE', 'FK_A09EB0E271F7E88B', 'IDX_A09EB0E271F7E88B'],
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
