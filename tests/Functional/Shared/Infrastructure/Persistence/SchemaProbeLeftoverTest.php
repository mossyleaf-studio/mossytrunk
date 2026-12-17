<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SchemaProbeLeftoverTest extends KernelTestCase
{
    public function testASchemaProbeTableLeftBehindIsNotPartOfTheSchema(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        $connection->executeStatement('CREATE TABLE schema_subscriber_check_ (id SERIAL PRIMARY KEY, random_key VARCHAR(14) NOT NULL)');
        $connection->executeStatement("INSERT INTO schema_subscriber_check_ (random_key) VALUES ('leftover')");

        self::assertNotContains('schema_subscriber_check_', $connection->createSchemaManager()->listTableNames());
        self::assertContains('app_user', $connection->createSchemaManager()->listTableNames());
    }
}
