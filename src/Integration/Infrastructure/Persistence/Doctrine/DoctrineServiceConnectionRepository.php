<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Persistence\Doctrine;

use App\Integration\Domain\ServiceConnection;
use App\Integration\Domain\ServiceConnectionRepository;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Types\UlidType;

final readonly class DoctrineServiceConnectionRepository implements ServiceConnectionRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function add(ServiceConnection $connection): void
    {
        $this->entityManager->persist($connection);
    }

    public function remove(ServiceConnection $connection): void
    {
        $this->entityManager->remove($connection);
    }

    public function find(string $service): ?ServiceConnection
    {
        return $this->scope->findOneBy(ServiceConnection::class, ['service' => $service]);
    }

    public function get(string $service): ServiceConnection
    {
        return $this->find($service) ?? throw new NotFound('service', $service);
    }

    public function storedTokenExpiry(ServiceConnection $connection): ?\DateTimeImmutable
    {
        $expiry = $this->entityManager->createQuery('SELECT c.authorization.tokenExpiresAt FROM '.ServiceConnection::class.' c WHERE c.id = :id')
            ->setParameter('id', $connection->id(), UlidType::NAME)
            ->getSingleScalarResult();

        return \is_string($expiry) ? new \DateTimeImmutable($expiry) : null;
    }

    public function all(): array
    {
        return $this->scope->findBy(ServiceConnection::class, orderBy: ['createdAt' => 'ASC', 'id' => 'ASC']);
    }
}
