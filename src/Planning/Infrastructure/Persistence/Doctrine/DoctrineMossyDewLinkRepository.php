<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\Persistence\Doctrine;

use App\Planning\Domain\MossyDewLink;
use App\Planning\Domain\MossyDewLinkRepository;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineMossyDewLinkRepository implements MossyDewLinkRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function add(MossyDewLink $link): void
    {
        $this->entityManager->persist($link);
    }

    public function remove(MossyDewLink $link): void
    {
        $this->entityManager->remove($link);
    }

    public function ofUser(Ulid $userId): ?MossyDewLink
    {
        return $this->scope->findOneBy(MossyDewLink::class, ['userId' => $userId]);
    }

    public function find(Ulid $id): ?MossyDewLink
    {
        return $this->scope->findOneBy(MossyDewLink::class, ['id' => $id]);
    }

    public function syncing(): array
    {
        return $this->scope->restrict($this->entityManager->createQueryBuilder()->select('l')->from(MossyDewLink::class, 'l'), 'l')
            ->andWhere('l.projectId IS NOT NULL')
            ->orderBy('l.id')
            ->getQuery()
            ->getResult();
    }
}
