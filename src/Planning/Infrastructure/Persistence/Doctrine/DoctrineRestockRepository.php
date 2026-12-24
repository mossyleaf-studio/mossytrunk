<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\Persistence\Doctrine;

use App\Event\Domain\Event;
use App\Planning\Domain\Restock;
use App\Planning\Domain\RestockRepository;
use App\Shared\Domain\BusinessTime;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineRestockRepository implements RestockRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function add(Restock $restock): void
    {
        $this->entityManager->persist($restock);
    }

    public function remove(Restock $restock): void
    {
        $this->entityManager->remove($restock);
    }

    public function get(Ulid $id): Restock
    {
        return $this->scope->get(Restock::class, $id, 'restock');
    }

    public function notPastOn(\DateTimeImmutable $today): array
    {
        return $this->query()
            ->join(Event::class, 'e', 'WITH', 'e.id = r.eventId')
            ->andWhere('e.period.start >= :today')
            ->setParameter('today', BusinessTime::day($today))
            ->getQuery()
            ->getResult();
    }

    public function ofEvent(Ulid $eventId): array
    {
        return $this->query()->andWhere('r.eventId = :event')->setParameter('event', $eventId, UlidType::NAME)->orderBy('r.leadDays', \SortDirection::Descending)->addOrderBy('r.id')->getQuery()->getResult();
    }

    private function query(): QueryBuilder
    {
        return $this->scope->restrict($this->entityManager->createQueryBuilder()->select('r')->from(Restock::class, 'r'), 'r');
    }

    public function linkedTo(Ulid $supplierOrderId): array
    {
        return $this->scope->findBy(Restock::class, ['supplierOrderId' => $supplierOrderId]);
    }
}
