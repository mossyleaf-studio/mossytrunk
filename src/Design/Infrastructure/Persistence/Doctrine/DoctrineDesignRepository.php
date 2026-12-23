<?php

declare(strict_types=1);

namespace App\Design\Infrastructure\Persistence\Doctrine;

use App\Design\Domain\Design;
use App\Design\Domain\DesignRepository;
use App\Design\Domain\Format;
use App\Product\Domain\Category;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Infrastructure\Persistence\Doctrine\SqlValue;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineDesignRepository implements DesignRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function add(Design $entity): void
    {
        $this->entityManager->persist($entity);
    }

    public function remove(Design $design): void
    {
        $this->entityManager->remove($design);
    }

    public function get(Ulid $id): Design
    {
        $result = $this->designs()
            ->andWhere('d.id = :id')
            ->setParameter('id', $id, UlidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof Design ? $result : throw new NotFound('design', (string) $id);
    }

    public function findByIds(array $ids): array
    {
        return $this->scope->findByIds(Design::class, $ids);
    }

    public function findByProduct(Ulid $productId): ?Design
    {
        $design = $this->scope->restrict($this->entityManager->createQueryBuilder()->select('d')->from(Design::class, 'd'), 'd')
            ->join('d.renditions', 'x')
            ->andWhere('x.productId = :product')
            ->setParameter('product', $productId, UlidType::NAME)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $design instanceof Design ? $design : null;
    }

    public function declinedInto(array $productIds): array
    {
        if ([] === $productIds) {
            return [];
        }

        $declinedInto = $this->entityManager->createQueryBuilder()
            ->select('d2.id')
            ->from(Design::class, 'd2')
            ->join('d2.renditions', 'x2')
            ->where('x2.productId IN (:products)')
            ->getDQL();

        return $this->designs()
            ->andWhere('d.id IN ('.$declinedInto.')')
            ->setParameter('products', array_map(static fn (Ulid $id): string => $id->toRfc4122(), $productIds), ArrayParameterType::STRING)
            ->getQuery()
            ->getResult();
    }

    public function inCollection(Ulid $collectionId): array
    {
        return $this->designs()
            ->andWhere('c.id = :collection')
            ->setParameter('collection', $collectionId, UlidType::NAME)
            ->getQuery()
            ->getResult();
    }

    public function usingCategory(Category $category): array
    {
        $usingCategory = $this->entityManager->createQueryBuilder()
            ->select('d2.id')
            ->from(Design::class, 'd2')
            ->join('d2.renditions', 'x2')
            ->join('x2.format', 'g2')
            ->where('g2.category = :category')
            ->getDQL();

        return $this->designs()
            ->andWhere('d.id IN ('.$usingCategory.')')
            ->setParameter('category', $category->id(), UlidType::NAME)
            ->getQuery()
            ->getResult();
    }

    public function countDeclinedOn(Format $format): int
    {
        return (int) $this->scope->restrict($this->entityManager->createQueryBuilder()->select('COUNT(DISTINCT d.id)')->from(Design::class, 'd'), 'd')
            ->join('d.renditions', 'x')
            ->andWhere('x.format = :format')
            ->setParameter('format', $format->id(), UlidType::NAME)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countInCollections(array $collectionIds): array
    {
        if ([] === $collectionIds) {
            return [];
        }

        $rows = $this->scope->restrict($this->entityManager->createQueryBuilder()->select('c.id AS collection', 'COUNT(d.id) AS designs')->from(Design::class, 'd'), 'd')
            ->join('d.collection', 'c')
            ->andWhere('c.id IN (:ids)')
            ->setParameter('ids', array_map(static fn (Ulid $id): string => $id->toRfc4122(), $collectionIds), ArrayParameterType::STRING)
            ->groupBy('c.id')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ((array) $rows as $row) {
            if (\is_array($row) && ($row['collection'] ?? null) instanceof Ulid) {
                $counts[(string) $row['collection']] = SqlValue::int($row['designs'] ?? 0);
            }
        }

        return $counts;
    }

    public function all(): array
    {
        return $this->designs()->getQuery()->getResult();
    }

    private function designs(): QueryBuilder
    {
        return $this->scope->restrict($this->entityManager->createQueryBuilder()->select('d', 'c', 'x', 'g', 't')->from(Design::class, 'd'), 'd')
            ->leftJoin('d.collection', 'c')
            ->leftJoin('d.renditions', 'x')
            ->leftJoin('x.format', 'g')
            ->leftJoin('g.category', 't')
            ->orderBy('d.createdAt', 'DESC')
            ->addOrderBy('d.id', 'ASC');
    }
}
