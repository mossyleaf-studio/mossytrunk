<?php

declare(strict_types=1);

namespace App\Reference\Infrastructure\Persistence\Doctrine;

use App\Reference\Domain\Referenced;
use App\Reference\Domain\ReferencedItems;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

abstract readonly class DoctrineReferencedItems implements ReferencedItems
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    /**
     * @return class-string<Referenced>
     */
    abstract protected function entity(): string;

    abstract protected function momentField(): string;

    public function referencesStartingWith(string $start): array
    {
        $references = $this->items()
            ->select('i.reference')
            ->andWhere('i.reference LIKE :start')
            ->setParameter('start', addcslashes($start, '%_\\').'%')
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_filter($references, is_string(...)));
    }

    public function count(): int
    {
        return (int) $this->items()->select('COUNT(i.id)')->getQuery()->getSingleScalarResult();
    }

    public function oldestFirst(): array
    {
        $items = $this->items()->orderBy('i.'.$this->momentField())->addOrderBy('i.id')->getQuery()->toIterable();

        return array_values(array_filter(iterator_to_array($items, false), static fn (mixed $item): bool => $item instanceof Referenced));
    }

    private function items(): QueryBuilder
    {
        return $this->scope->restrict($this->entityManager->createQueryBuilder()->select('i')->from($this->entity(), 'i'), 'i');
    }
}
