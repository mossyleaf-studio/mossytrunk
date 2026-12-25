<?php

declare(strict_types=1);

namespace App\Discount\Infrastructure\Persistence\Doctrine;

use App\Discount\Domain\CategoryTarget;
use App\Discount\Domain\DiscountRule;
use App\Discount\Domain\DiscountRuleRepository;
use App\Discount\Domain\ProductTarget;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineDiscountRuleRepository implements DiscountRuleRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function add(DiscountRule $rule): void
    {
        $this->entityManager->persist($rule);
    }

    public function remove(DiscountRule $rule): void
    {
        $this->entityManager->remove($rule);
    }

    public function get(Ulid $id): DiscountRule
    {
        return $this->scope->get(DiscountRule::class, $id, 'discount');
    }

    public function count(): int
    {
        return $this->scope->count(DiscountRule::class, []);
    }

    public function all(): array
    {
        return $this->scope->restrict($this->entityManager->createQueryBuilder()->select('r', 'c', 't')->from(DiscountRule::class, 'r'), 'r')
            ->leftJoin('r.conditions', 'c')
            ->leftJoin('c.targets', 't')
            ->orderBy('r.name')
            ->addOrderBy('r.id')
            ->addOrderBy('c.id')
            ->addOrderBy('t.id')
            ->getQuery()
            ->getResult();
    }

    public function targeting(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $onProducts = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(pc.rule)')
            ->from(ProductTarget::class, 'p')
            ->join('p.condition', 'pc')
            ->where('p.productId IN (:ids)')
            ->getDQL();
        $onCategories = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(tc.rule)')
            ->from(CategoryTarget::class, 't2')
            ->join('t2.condition', 'tc')
            ->where('t2.categoryId IN (:ids) OR t2.collectionId IN (:ids)')
            ->getDQL();

        return $this->scope->restrict($this->entityManager->createQueryBuilder()->select('r', 'c', 't')->from(DiscountRule::class, 'r'), 'r')
            ->leftJoin('r.conditions', 'c')
            ->leftJoin('c.targets', 't')
            ->andWhere(\sprintf('(r.id IN (%s) OR r.id IN (%s))', $onProducts, $onCategories))
            ->setParameter('ids', array_map(static fn (Ulid $id): string => $id->toRfc4122(), $ids), ArrayParameterType::STRING)
            ->orderBy('r.name')
            ->addOrderBy('r.id')
            ->addOrderBy('c.id')
            ->addOrderBy('t.id')
            ->getQuery()
            ->getResult();
    }
}
