<?php

declare(strict_types=1);

namespace App\Design\Infrastructure\Persistence\Doctrine;

use App\Design\Domain\Gabarit;
use App\Design\Domain\GabaritRepository;
use App\Product\Domain\ProductType;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineGabaritRepository implements GabaritRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function add(Gabarit $entity): void
    {
        $this->entityManager->persist($entity);
    }

    public function remove(Gabarit $gabarit): void
    {
        $this->entityManager->remove($gabarit);
    }

    public function get(Ulid $id): Gabarit
    {
        return $this->scope->get(Gabarit::class, $id, 'template');
    }

    public function findByName(string $name): ?Gabarit
    {
        return $this->scope->namedIgnoringCase(Gabarit::class, $name);
    }

    public function ofType(ProductType $type): array
    {
        return $this->scope->findBy(Gabarit::class, ['type' => $type], ['name' => 'ASC', 'id' => 'ASC']);
    }

    public function all(): array
    {
        return $this->scope->findBy(Gabarit::class, orderBy: ['name' => 'ASC', 'id' => 'ASC']);
    }
}
