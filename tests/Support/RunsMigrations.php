<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use PHPUnit\Framework\Assert;
use Psr\Log\NullLogger;

trait RunsMigrations
{
    private static function migrate(string $version): void
    {
        require_once \sprintf('%s/../../migrations/%s.php', __DIR__, $version);
        $class = 'DoctrineMigrations\\'.$version;
        $connection = self::getContainer()->get(Connection::class);
        $migration = new $class($connection, new NullLogger());
        Assert::assertInstanceOf(AbstractMigration::class, $migration);
        $migration->up(new Schema());
        foreach ($migration->getSql() as $query) {
            $connection->executeStatement($query->getStatement());
        }
    }
}
