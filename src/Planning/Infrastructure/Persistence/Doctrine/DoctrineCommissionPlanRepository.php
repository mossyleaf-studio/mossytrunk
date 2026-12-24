<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\Persistence\Doctrine;

use App\Planning\Domain\CommissionPlan;
use App\Planning\Domain\CommissionPlanRepository;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineCommissionPlanRepository implements CommissionPlanRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function add(CommissionPlan $plan): void
    {
        $this->entityManager->persist($plan);
    }

    public function remove(CommissionPlan $plan): void
    {
        $this->entityManager->remove($plan);
    }

    public function ofCommission(Ulid $commissionId): ?CommissionPlan
    {
        return $this->scope->findOneBy(CommissionPlan::class, ['commissionId' => $commissionId]);
    }

    public function all(): array
    {
        return $this->scope->restrict($this->entityManager->createQueryBuilder()->select('p')->from(CommissionPlan::class, 'p'), 'p')->getQuery()->getResult();
    }
}
