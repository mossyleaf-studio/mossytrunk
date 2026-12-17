<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine;

use App\Shared\Application\Reloading;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineReloading implements Reloading
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function reload(object $entity): void
    {
        $this->entityManager->refresh($entity);
    }
}
