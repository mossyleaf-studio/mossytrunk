<?php

declare(strict_types=1);

namespace App\Accounting\Infrastructure\Persistence\Doctrine;

use App\Accounting\Domain\UrssafDeclaration;
use App\Accounting\Domain\UrssafDeclarationRepository;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineUrssafDeclarationRepository implements UrssafDeclarationRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function add(UrssafDeclaration $declaration): void
    {
        $this->entityManager->persist($declaration);
    }

    public function remove(UrssafDeclaration $declaration): void
    {
        $this->entityManager->remove($declaration);
    }

    public function find(string $period): ?UrssafDeclaration
    {
        return $this->scope->findOneBy(UrssafDeclaration::class, ['period' => $period]);
    }

    public function all(): array
    {
        return $this->scope->findBy(UrssafDeclaration::class);
    }
}
