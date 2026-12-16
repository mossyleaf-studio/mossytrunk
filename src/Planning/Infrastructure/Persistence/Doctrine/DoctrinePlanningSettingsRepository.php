<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\Persistence\Doctrine;

use App\Planning\Domain\PlanningSettings;
use App\Planning\Domain\PlanningSettingsRepository;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrinePlanningSettingsRepository implements PlanningSettingsRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function current(): ?PlanningSettings
    {
        return $this->scope->findOneBy(PlanningSettings::class, []);
    }

    public function add(PlanningSettings $settings): void
    {
        $this->entityManager->persist($settings);
    }
}
