<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine;

use App\Identity\Domain\SecretName;
use App\Identity\Domain\Workspace;
use App\Identity\Domain\WorkspaceSecret;
use App\Identity\Domain\WorkspaceSecretRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineWorkspaceSecretRepository implements WorkspaceSecretRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function add(WorkspaceSecret $secret): void
    {
        $this->entityManager->persist($secret);
    }

    public function remove(WorkspaceSecret $secret): void
    {
        $this->entityManager->remove($secret);
    }

    public function find(Workspace $workspace, SecretName $name): ?WorkspaceSecret
    {
        return $this->entityManager->getRepository(WorkspaceSecret::class)->findOneBy(['workspace' => $workspace, 'name' => $name->value]);
    }

    public function legacy(): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('secret')
            ->from(WorkspaceSecret::class, 'secret')
            ->where('secret.ciphertext LIKE :legacy')
            ->setParameter('legacy', 'v1:%')
            ->getQuery()
            ->getResult();
    }
}
