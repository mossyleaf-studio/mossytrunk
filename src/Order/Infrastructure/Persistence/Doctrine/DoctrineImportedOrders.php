<?php

declare(strict_types=1);

namespace App\Order\Infrastructure\Persistence\Doctrine;

use App\Order\Domain\ImportedOrders;
use App\Order\Domain\ImportedSale;
use App\Order\Domain\Order;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;

final readonly class DoctrineImportedOrders implements ImportedOrders
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function importedExternalIds(string $source, array $externalIds): array
    {
        if ([] === $externalIds) {
            return [];
        }

        $ids = $this->scope->restrict($this->entityManager->createQueryBuilder()->select('s.externalId')->from(ImportedSale::class, 's'), 's')
            ->andWhere('s.externalId IN (:ids)')
            ->andWhere('s.source = :source')
            ->setParameter('source', $source)
            ->setParameter('ids', $externalIds, ArrayParameterType::STRING)
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_map(static fn (mixed $id): string => \is_scalar($id) ? (string) $id : '', $ids));
    }

    public function latestImportedPlacedAt(string $source): ?\DateTimeImmutable
    {
        $latest = $this->scope->restrict($this->entityManager->createQueryBuilder()->select('o.placedAt')->from(Order::class, 'o'), 'o')
            ->join('o.importedSales', 'i')
            ->andWhere('i.source = :source')
            ->setParameter('source', $source)
            ->orderBy('o.placedAt', \SortDirection::Descending)
            ->addOrderBy('o.id')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return \is_array($latest) && ($latest['placedAt'] ?? null) instanceof \DateTimeImmutable ? $latest['placedAt'] : null;
    }

    public function awaitingSaleFees(string $source): array
    {
        return $this->scope->restrict($this->entityManager->createQueryBuilder()->select('o', 'i')->from(Order::class, 'o'), 'o')
            ->join('o.importedSales', 'i')
            ->andWhere('o.id IN (SELECT IDENTITY(s.order) FROM '.ImportedSale::class.' s WHERE s.source = :source AND s.fee IS NULL)')
            ->setParameter('source', $source)
            ->getQuery()
            ->getResult();
    }

    public function importedAsOneOf(string $source, array $externalIds): array
    {
        if ([] === $externalIds) {
            return [];
        }

        $query = $this->scope->restrict($this->entityManager->createQueryBuilder()->select('o')->from(Order::class, 'o'), 'o')
            ->orderBy('o.placedAt', \SortDirection::Descending)
            ->addOrderBy('o.id')
            ->andWhere('o.id IN (SELECT IDENTITY(s.order) FROM '.ImportedSale::class.' s WHERE s.source = :source AND s.externalId IN (:ids))')
            ->setParameter('source', $source)
            ->setParameter('ids', $externalIds, ArrayParameterType::STRING)
            ->getQuery();
        $query->setFetchMode(Order::class, 'lines', ClassMetadata::FETCH_EAGER);
        $query->setFetchMode(Order::class, 'importedSales', ClassMetadata::FETCH_EAGER);

        return $query->getResult();
    }
}
