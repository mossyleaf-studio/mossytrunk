<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine;

use App\Shared\Application\AtomicChange;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineAtomicChange implements AtomicChange
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceLock $lock,
    ) {
    }

    public function apply(callable $change, ?Ulid $workspace = null): mixed
    {
        return $this->entityManager->wrapInTransaction(function () use ($change, $workspace): mixed {
            $this->lock->take($workspace);

            return $change();
        });
    }
}
