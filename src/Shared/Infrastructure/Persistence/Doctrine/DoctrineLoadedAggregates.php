<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine;

use App\Shared\Application\LoadedAggregates;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

final readonly class DoctrineLoadedAggregates implements LoadedAggregates
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ManagerRegistry $managers,
    ) {
    }

    public function forget(): void
    {
        if (!$this->entityManager->isOpen()) {
            $this->managers->resetManager();
        }
        $this->entityManager->clear();
    }
}
