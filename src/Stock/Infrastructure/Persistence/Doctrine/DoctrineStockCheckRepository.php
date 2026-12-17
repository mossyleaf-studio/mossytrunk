<?php

declare(strict_types=1);

namespace App\Stock\Infrastructure\Persistence\Doctrine;

use App\Shared\Domain\Exception\NotFound;
use App\Shared\Domain\ItemKey;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use App\Stock\Domain\StockCheck;
use App\Stock\Domain\StockCheckRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineStockCheckRepository implements StockCheckRepository
{
    private const string COUNTING = "EXISTS (SELECT 1 FROM App\\Stock\\Domain\\StockCheckLine x WHERE x.check = c AND x.productId = :product AND COALESCE(x.variant, '') = :variant)";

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

    public function countedAfter(Ulid $movementId, ItemKey $key): bool
    {
        $found = $this->scope->restrict($this->entityManager->createQueryBuilder()->select('c.id')->from(StockCheck::class, 'c'), 'c')
            ->andWhere('c.id > :movement')
            ->andWhere(self::COUNTING)
            ->setParameter('movement', $movementId, UlidType::NAME)
            ->setParameter('product', $key->productId, UlidType::NAME)
            ->setParameter('variant', $key->variant ?? '')
            ->setMaxResults(1)
            ->getQuery()
            ->getResult();

        return [] !== $found;
    }

    public function ofItem(ItemKey $key): array
    {
        return $this->checks()
            ->andWhere(self::COUNTING)
            ->setParameter('product', $key->productId, UlidType::NAME)
            ->setParameter('variant', $key->variant ?? '')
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
            ->orderBy('c.checkedAt', 'DESC');
    }
}
