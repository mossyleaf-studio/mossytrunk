<?php

declare(strict_types=1);

namespace App\Tests\Support\WorkspaceFilters;

use App\Identity\Domain\Workspace;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DependencyInjection\ContainerInterface;

trait AssertsReaderFiltered
{
    /**
     * @param \Closure(ContainerInterface, Arranged): mixed $read
     */
    #[DataProvider('readers')]
    public function testAReaderHidesAnotherWorkspaceUntilItsFilterIsNeutralised(string $neutralise, \Closure $read): void
    {
        $world = self::arrangeInAtelierA();
        self::actAsMemberOf('Atelier B');
        $container = self::getContainer();
        $container->get(EntityManagerInterface::class)->clear();

        self::assertFalse(self::sees($read, $container, $world), 'Atelier B must not see the data of Atelier A.');

        $container->get(EntityManagerInterface::class)->clear();
        try {
            if ('sql' === $neutralise) {
                NeutralisedFilters::$sql = true;
            } else {
                NeutralisedFilters::$owner = $container->get(EntityManagerInterface::class)->getRepository(Workspace::class)->findOneBy(['name' => 'Atelier A']);
            }
            self::assertTrue(self::sees($read, $container, $world), 'Without its workspace filter the reader must return the data of Atelier A, else the row proves nothing.');
        } finally {
            NeutralisedFilters::reset();
        }
    }
}
