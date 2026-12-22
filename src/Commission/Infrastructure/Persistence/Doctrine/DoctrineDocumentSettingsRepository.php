<?php

declare(strict_types=1);

namespace App\Commission\Infrastructure\Persistence\Doctrine;

use App\Commission\Domain\DocumentSettings;
use App\Commission\Domain\DocumentSettingsRepository;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineDocumentSettingsRepository implements DocumentSettingsRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function current(): ?DocumentSettings
    {
        return $this->scope->findOneBy(DocumentSettings::class, []);
    }

    public function add(DocumentSettings $settings): void
    {
        $this->entityManager->persist($settings);
    }
}
