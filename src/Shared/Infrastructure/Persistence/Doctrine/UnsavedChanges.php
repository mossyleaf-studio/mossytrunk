<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class UnsavedChanges
{
    private const array CHECKED_ENVIRONMENTS = ['dev', 'test'];

    public function __construct(
        private EntityManagerInterface $entityManager,
        #[Autowire('%kernel.environment%')]
        private string $environment,
    ) {
    }

    public function refuse(): void
    {
        if (!\in_array($this->environment, self::CHECKED_ENVIRONMENTS, true)) {
            return;
        }

        $unitOfWork = $this->entityManager->getUnitOfWork();
        $unitOfWork->computeChangeSets();
        $changed = [
            ...$unitOfWork->getScheduledEntityInsertions(),
            ...$unitOfWork->getScheduledEntityUpdates(),
            ...$unitOfWork->getScheduledEntityDeletions(),
        ];
        if ([] !== $changed) {
            throw new WriteDuringRead(array_values(array_unique(array_map(get_debug_type(...), $changed))));
        }
    }
}
