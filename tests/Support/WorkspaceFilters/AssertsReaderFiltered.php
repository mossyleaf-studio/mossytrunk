<?php

declare(strict_types=1);

namespace App\Tests\Support\WorkspaceFilters;

use App\Identity\Domain\Workspace;
use DAMA\DoctrineTestBundle\Doctrine\DBAL\StaticDriver;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

trait AssertsReaderFiltered
{
    public function testEveryReaderHidesAnotherWorkspaceUntilItsFilterIsNeutralised(): void
    {
        $world = self::arrangeInAtelierA();
        self::getContainer()->get(Connection::class)->commit();
        self::ensureKernelShutdown();
        StaticDriver::createSavepoint();

        $names = [];
        $failures = [];
        try {
            foreach (self::readers() as $name => [$neutralise, $read]) {
                if (\in_array($name, $names, true)) {
                    $failures[] = \sprintf('%s: two rows carry this name.', $name);
                }
                $names[] = $name;
                $check = 'must not see';
                try {
                    self::actAsMemberOf('Atelier B');
                    $container = self::getContainer();
                    $entityManager = $container->get(EntityManagerInterface::class);
                    $entityManager->clear();
                    self::assertFalse(self::sees($read, $container, $world), 'Atelier B must not see the data of Atelier A.');

                    $check = 'without its filter';
                    $entityManager->clear();
                    if ('sql' === $neutralise) {
                        NeutralisedFilters::$sql = true;
                    } else {
                        NeutralisedFilters::$owner = $entityManager->getRepository(Workspace::class)->findOneBy(['name' => 'Atelier A']);
                    }
                    self::assertTrue(self::sees($read, $container, $world), 'Without its workspace filter the reader must return the data of Atelier A, else the row proves nothing.');
                } catch (\Throwable $failure) {
                    $failures[] = \sprintf('%s, %s: %s', $name, $check, $failure->getMessage());
                } finally {
                    NeutralisedFilters::reset();
                    self::ensureKernelShutdown();
                    StaticDriver::rollBackToSavepoint();
                }
            }
        } finally {
            StaticDriver::rollBackAndReleaseSavepoint();
        }

        self::assertNotSame([], $names, 'No row was checked.');
        self::assertSame([], $failures);
    }
}
