<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Persistence;

use App\Infrastructure\Persistence\Doctrine\DeclaredForeignKeys;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use PHPUnit\Framework\TestCase;

final class DeclaredForeignKeysTest extends TestCase
{
    public function testDeclaresTheForeignKeyWithItsNameAndOnDelete(): void
    {
        $schema = $this->schemaWith('orders', 'sales_channel');

        $schema = $this->declared($schema, [['orders', 'channel_id', 'sales_channel', 'SET NULL', 'fk_orders_channel', 'idx_orders_channel']]);

        $foreignKey = $schema->getTable('orders')->getForeignKey('fk_orders_channel');
        self::assertSame(['channel_id'], $foreignKey->getLocalColumns());
        self::assertSame('sales_channel', $foreignKey->getForeignTableName());
        self::assertSame(['id'], $foreignKey->getForeignColumns());
        self::assertSame(ReferentialAction::SET_NULL, $foreignKey->getOnDeleteAction());
        self::assertTrue($schema->getTable('orders')->hasIndex('idx_orders_channel'));
    }

    public function testWithoutOnDeleteTheForeignKeyHasNoAction(): void
    {
        $schema = $this->schemaWith('orders', 'sales_channel');

        $schema = $this->declared($schema, [['orders', 'channel_id', 'sales_channel', null, 'fk_orders_channel', 'idx_orders_channel']]);

        self::assertNull($schema->getTable('orders')->getForeignKey('fk_orders_channel')->onDelete());
    }

    public function testKeepsAnIndexThatAlreadyExists(): void
    {
        $schema = $this->schemaWith('orders', 'sales_channel');
        $schema->getTable('orders')->addIndex(['channel_id'], 'idx_orders_channel');

        $schema = $this->declared($schema, [['orders', 'channel_id', 'sales_channel', 'CASCADE', 'fk_orders_channel', 'idx_orders_channel']]);

        self::assertCount(1, $schema->getTable('orders')->getIndexes());
    }

    public function testSkipsATableAbsentFromTheSchema(): void
    {
        $schema = $this->schemaWith('orders');

        $schema = $this->declared($schema, [
            ['orders', 'channel_id', 'sales_channel', 'SET NULL', 'fk_orders_channel', 'idx_orders_channel'],
            ['missing', 'channel_id', 'orders', 'SET NULL', 'fk_missing_channel', 'idx_missing_channel'],
        ]);

        self::assertSame([], $schema->getTable('orders')->getForeignKeys());
        self::assertFalse($schema->hasTable('missing'));
    }

    private function schemaWith(string ...$tables): Schema
    {
        $schema = new Schema();
        foreach ($tables as $name) {
            $table = $schema->createTable($name);
            $table->addColumn('id', Types::STRING);
            $table->addColumn('channel_id', Types::STRING, ['notnull' => false]);
        }

        return $schema;
    }

    /** @param list<array{non-empty-string, non-empty-string, non-empty-string, ?string, string, string}> $foreignKeys */
    private function declared(Schema $schema, array $foreignKeys): Schema
    {
        $args = new GenerateSchemaEventArgs($this->createStub(EntityManagerInterface::class), $schema);

        (new DeclaredForeignKeys($foreignKeys))($args);

        return $args->getSchema();
    }
}
