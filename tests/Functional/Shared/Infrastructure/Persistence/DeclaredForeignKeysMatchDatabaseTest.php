<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Infrastructure\Persistence;

use App\Shared\Infrastructure\Persistence\Doctrine\DeclaredForeignKeys;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DeclaredForeignKeysMatchDatabaseTest extends KernelTestCase
{
    public function testMappingAndDeclaredForeignKeysMatchTheMigratedDatabase(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $mapped = (new SchemaTool($em))->getSchemaFromMetadata($em->getMetadataFactory()->getAllMetadata());
        $migrated = $em->getConnection()->createSchemaManager()->introspectSchema();

        self::assertSame($this->foreignKeys($migrated, named: false), $this->foreignKeys($mapped, named: false));
        $declared = $this->foreignKeys($mapped, named: true);
        self::assertCount(\count(DeclaredForeignKeys::FOREIGN_KEYS), $declared);
        self::assertSame([], array_diff($declared, $this->foreignKeys($migrated, named: true)));
    }

    /** @return list<string> */
    private function foreignKeys(Schema $schema, bool $named): array
    {
        $foreignKeys = [];
        foreach ($schema->getTables() as $table) {
            foreach ($table->getForeignKeys() as $fk) {
                $name = strtolower($fk->getObjectName()?->toString() ?? '');
                if ($named && '' === $name) {
                    continue;
                }
                $foreignKeys[] = sprintf(
                    '%s %s (%s) -> %s (%s) on delete %s',
                    $table->getName(),
                    $named ? $name : '',
                    implode(',', $fk->getLocalColumns()),
                    $fk->getForeignTableName(),
                    implode(',', $fk->getForeignColumns()),
                    $fk->onDelete() ?? 'NO ACTION',
                );
            }
        }
        sort($foreignKeys);

        return $foreignKeys;
    }
}
