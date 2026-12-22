<?php

declare(strict_types=1);

namespace App\Commission\Infrastructure\Persistence\Doctrine;

use App\Commission\Domain\Customer;
use App\Commission\Domain\CustomerRepository;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineCustomerRepository implements CustomerRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function add(Customer $customer): void
    {
        $this->entityManager->persist($customer);
    }

    public function get(Ulid $id): Customer
    {
        return $this->scope->get(Customer::class, $id, 'customer');
    }

    public function remove(Customer $customer): void
    {
        $this->entityManager->remove($customer);
    }

    public function all(): array
    {
        return $this->scope->findBy(Customer::class, orderBy: ['name' => 'ASC', 'id' => 'ASC']);
    }
}
