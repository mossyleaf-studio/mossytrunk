<?php

declare(strict_types=1);

namespace App\Commission\Infrastructure\Persistence\Doctrine;

use App\Commission\Domain\Commission;
use App\Commission\Domain\CommissionRepository;
use App\Commission\Domain\Customer;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineCommissionRepository implements CommissionRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function add(Commission $commission): void
    {
        $this->entityManager->persist($commission);
    }

    public function get(Ulid $id): Commission
    {
        return $this->scope->get(Commission::class, $id, 'commission');
    }

    public function remove(Commission $commission): void
    {
        $this->entityManager->remove($commission);
    }

    public function existsFor(Customer $customer): bool
    {
        return $this->scope->count(Commission::class, ['customer' => $customer]) > 0;
    }
}
