<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\Persistence\Doctrine;

use App\Planning\Domain\MossyDewLink;
use App\Planning\Domain\SyncedTask;
use App\Planning\Domain\SyncedTaskRepository;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineSyncedTaskRepository implements SyncedTaskRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function add(SyncedTask $task): void
    {
        $this->entityManager->persist($task);
    }

    public function remove(SyncedTask $task): void
    {
        $this->entityManager->remove($task);
    }

    public function ofLink(MossyDewLink $link): array
    {
        return $this->scope->findBy(SyncedTask::class, ['link' => $link], ['id' => 'ASC']);
    }
}
