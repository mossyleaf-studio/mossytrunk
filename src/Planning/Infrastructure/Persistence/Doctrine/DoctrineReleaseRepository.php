<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\Persistence\Doctrine;

use App\Planning\Domain\Release;
use App\Planning\Domain\ReleaseRepository;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineReleaseRepository implements ReleaseRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function add(Release $release): void
    {
        $this->entityManager->persist($release);
    }

    public function remove(Release $release): void
    {
        $this->entityManager->remove($release);
    }

    public function get(Ulid $id): Release
    {
        return $this->scope->get(Release::class, $id, 'release');
    }

    public function find(Ulid $id): ?Release
    {
        return $this->scope->find(Release::class, $id);
    }

    public function findByIds(array $ids): array
    {
        return $this->scope->findByIds(Release::class, $ids);
    }

    public function ofCollection(Ulid $collectionId): ?Release
    {
        return $this->scope->findOneBy(Release::class, ['subject.collectionId' => $collectionId]);
    }

    public function ofDesign(Ulid $designId): ?Release
    {
        return $this->scope->findOneBy(Release::class, ['subject.designId' => $designId]);
    }

    public function all(): array
    {
        return $this->query()->getQuery()->getResult();
    }

    public function ofEvent(Ulid $eventId): array
    {
        return $this->query()->andWhere('r.eventId = :event')->setParameter('event', $eventId, UlidType::NAME)->orderBy('r.id')->getQuery()->getResult();
    }

    private function query(): QueryBuilder
    {
        return $this->scope->restrict($this->entityManager->createQueryBuilder()->select('r')->from(Release::class, 'r'), 'r');
    }
}
