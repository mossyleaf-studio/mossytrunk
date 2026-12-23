<?php

declare(strict_types=1);

namespace App\Tests\Unit\Tooling;

use App\Tests\Support\RefuseEmptyMigrations;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Event\MigrationsEventArgs;
use Doctrine\Migrations\Metadata\MigrationPlan;
use Doctrine\Migrations\Metadata\MigrationPlanList;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Direction;
use Doctrine\Migrations\Version\Version;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class RefuseEmptyMigrationsTest extends TestCase
{
    public function testAMigrationThatRanNoSqlFailsTheMigrate(): void
    {
        $connection = $this->createStub(Connection::class);
        $migration = new class($connection, new NullLogger()) extends AbstractMigration {
            public function up(Schema $schema): void
            {
            }
        };
        $plan = new MigrationPlan(new Version('Empty'), $migration, Direction::UP);

        $this->expectException(\LogicException::class);

        (new RefuseEmptyMigrations())->onMigrationsMigrated(new MigrationsEventArgs($connection, new MigrationPlanList([$plan], Direction::UP), new MigratorConfiguration()));
    }
}
