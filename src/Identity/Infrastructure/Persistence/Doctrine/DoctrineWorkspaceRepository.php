<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine;

use App\Identity\Domain\Workspace;
use App\Identity\Domain\WorkspaceRepository;
use App\Shared\Domain\Exception\NotFound;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineWorkspaceRepository implements WorkspaceRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function add(Workspace $workspace): void
    {
        $this->entityManager->persist($workspace);
    }

    public function get(Ulid $id): Workspace
    {
        return $this->entityManager->find(Workspace::class, $id) ?? throw new NotFound('workspace', (string) $id);
    }

    public function findByName(string $name): ?Workspace
    {
        return $this->entityManager->getRepository(Workspace::class)->findOneBy(['name' => trim($name)]);
    }

    public function findInvitedByName(string $name): ?Workspace
    {
        return $this->entityManager->getRepository(Workspace::class)->findOneBy(['name' => trim($name), 'invited' => true]);
    }

    public function nameTaken(string $name): bool
    {
        return null !== $this->findByName($name);
    }
}
