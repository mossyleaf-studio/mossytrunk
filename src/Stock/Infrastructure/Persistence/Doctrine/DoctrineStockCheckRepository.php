<?php

declare(strict_types=1);

namespace App\Stock\Infrastructure\Persistence\Doctrine;

use App\Shared\Domain\Exception\NotFound;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use App\Stock\Domain\StockCheck;
use App\Stock\Domain\StockCheckRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineStockCheckRepository implements StockCheckRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function add(StockCheck $check): void
    {
        $this->entityManager->persist($check);
    }

    public function get(Ulid $id): StockCheck
    {
        $result = $this->checks()
            ->andWhere('c.id = :id')
            ->setParameter('id', $id, UlidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof StockCheck ? $result : throw new NotFound('stock_check', (string) $id);
    }

    public function ofEvent(Ulid $eventId): array
    {
        return $this->checks()
            ->andWhere('c.eventId = :event')
            ->setParameter('event', $eventId, UlidType::NAME)
            ->getQuery()
            ->getResult();
    }

    public function countingProduct(Ulid $productId): array
    {
        return $this->checks()
            ->andWhere('EXISTS (SELECT 1 FROM '.StockCheck::class.' p JOIN p.lines pl WHERE p = c AND pl.itemKey.productId = :product)')
            ->setParameter('product', $productId, UlidType::NAME)
            ->getQuery()
            ->getResult();
    }

    public function countingProducts(array $productIds): array
    {
        return [] === $productIds ? [] : $this->checks()
            ->andWhere('EXISTS (SELECT 1 FROM '.StockCheck::class.' m JOIN m.lines ml WHERE m = c AND ml.itemKey.productId IN (:products))')
            ->setParameter('products', array_map(static fn (Ulid $id): string => $id->toRfc4122(), $productIds), ArrayParameterType::STRING)
            ->getQuery()
            ->getResult();
    }

    public function withUnexplainedUnits(): array
    {
        return $this->checks()
            ->andWhere('EXISTS (SELECT 1 FROM '.StockCheck::class.' u JOIN u.lines ul WHERE u = c AND ul.unexplained > 0 AND ul.supply = false)')
            ->getQuery()
            ->getResult();
    }

    public function consumingSupplies(): array
    {
        return $this->checks()
            ->andWhere('EXISTS (SELECT 1 FROM '.StockCheck::class.' s JOIN s.lines sl WHERE s = c AND sl.supply = true AND sl.unexplained > 0)')
            ->getQuery()
            ->getResult();
    }

    private function checks(): QueryBuilder
    {
        return $this->scope->restrict($this->entityManager->createQueryBuilder()->select('c', 'l')->from(StockCheck::class, 'c'), 'c')
            ->leftJoin('c.lines', 'l')
            ->orderBy('c.checkedAt', \SortDirection::Descending)
            ->addOrderBy('c.id', \SortDirection::Descending)
            ->addOrderBy('l.id');
    }
}
