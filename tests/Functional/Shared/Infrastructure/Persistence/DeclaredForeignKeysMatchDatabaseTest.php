<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Infrastructure\Persistence;

use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DeclaredForeignKeysMatchDatabaseTest extends KernelTestCase
{
    public function testMappingAndDeclaredForeignKeysMatchTheMigratedDatabase(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $mapped = $this->foreignKeys((new SchemaTool($em))->getSchemaFromMetadata($em->getMetadataFactory()->getAllMetadata()));
        $migrated = $this->foreignKeys($em->getConnection()->createSchemaManager()->introspectSchema());

        self::assertSame($migrated, $mapped);
    }

    /** @return array<string, list<string>> */
    private function foreignKeys(Schema $schema): array
    {
        $foreignKeys = [];
        foreach ($schema->getTables() as $table) {
            $rows = array_map(
                static fn (ForeignKeyConstraint $fk): string => sprintf(
                    '%s (%s) -> %s (%s) on delete %s',
                    strtolower($fk->getObjectName()?->toString() ?? ''),
                    implode(',', $fk->getLocalColumns()),
                    $fk->getForeignTableName(),
                    implode(',', $fk->getForeignColumns()),
                    $fk->onDelete() ?? 'NO ACTION',
                ),
                $table->getForeignKeys(),
            );
            sort($rows);
            if ([] !== $rows) {
                $foreignKeys[$table->getName()] = $rows;
            }
        }
        ksort($foreignKeys);

        return $foreignKeys;
    }
}
