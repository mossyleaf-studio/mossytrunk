<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\Migrations\Event\MigrationsEventArgs;
use Doctrine\Migrations\Events;
use Doctrine\Migrations\Version\Direction;

#[AsDoctrineListener(event: Events::onMigrationsMigrated)]
final class RefuseEmptyMigrations
{
    public function onMigrationsMigrated(MigrationsEventArgs $event): void
    {
        foreach ($event->getPlan()->getItems() as $plan) {
            if (Direction::UP === $plan->getDirection() && [] === $plan->getMigration()->getSql()) {
                throw new \LogicException(\sprintf('%s ran without any SQL statement: give it one that also holds on an empty database.', $plan->getVersion()));
            }
        }
    }
}
