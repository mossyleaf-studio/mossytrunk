<?php

declare(strict_types=1);

namespace App\Event\Infrastructure\Persistence\Doctrine;

use App\Event\Domain\Event;
use App\Event\Domain\EventRepository;
use App\Event\Domain\EventStatus;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\DateRange;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineEventRepository implements EventRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function add(Event $event): void
    {
        $this->entityManager->persist($event);
    }

    public function get(Ulid $id): Event
    {
        return $this->scope->get(Event::class, $id, 'event');
    }

    public function findByIds(array $ids): array
    {
        return $this->scope->findByIds(Event::class, $ids);
    }

    public function findCovering(\DateTimeImmutable $moment): ?Event
    {
        $result = $this->confirmed()
            ->andWhere('e.period.start <= :day')
            ->andWhere('e.period.end >= :day')
            ->setParameter('day', BusinessTime::day($moment))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof Event ? $result : null;
    }

    public function findOverlapping(DateRange $period, ?Ulid $except = null): ?Event
    {
        $query = $this->confirmed()
            ->andWhere('e.period.start <= :end')
            ->andWhere('e.period.end >= :start')
            ->setParameter('start', $period->start(), Types::DATE_IMMUTABLE)
            ->setParameter('end', $period->end(), Types::DATE_IMMUTABLE)
            ->setMaxResults(1);

        if (null !== $except) {
            $query->andWhere('e.id != :except')->setParameter('except', $except, UlidType::NAME);
        }

        $result = $query->getQuery()->getOneOrNullResult();

        return $result instanceof Event ? $result : null;
    }

    public function all(): array
    {
        return $this->confirmed()
            ->addSelect('x', 'd')
            ->leftJoin('e.expenses', 'x')
            ->leftJoin('e.donations', 'd')
            ->orderBy('e.period.start', \SortDirection::Descending)
            ->addOrderBy('e.id', \SortDirection::Descending)
            ->addOrderBy('x.createdAt')
            ->addOrderBy('x.id')
            ->addOrderBy('d.id')
            ->getQuery()
            ->getResult();
    }

    public function notOverOn(\DateTimeImmutable $today): array
    {
        return $this->confirmed()
            ->andWhere('e.period.end >= :today')
            ->setParameter('today', BusinessTime::day($today))
            ->orderBy('e.period.start')
            ->addOrderBy('e.id')
            ->getQuery()
            ->getResult();
    }

    public function unconfirmed(): array
    {
        return $this->events()
            ->andWhere('e.status != :confirmed')
            ->setParameter('confirmed', EventStatus::Confirmed)
            ->orderBy('e.period.start')
            ->addOrderBy('e.id')
            ->getQuery()
            ->getResult();
    }

    public function forCalendar(): array
    {
        return $this->events()
            ->andWhere('e.status NOT IN (:hidden)')
            ->setParameter('hidden', [EventStatus::Refused, EventStatus::Dropped])
            ->orderBy('e.period.start')
            ->addOrderBy('e.id')
            ->getQuery()
            ->getResult();
    }

    private function confirmed(): QueryBuilder
    {
        return $this->events()
            ->andWhere('e.status = :confirmed')
            ->setParameter('confirmed', EventStatus::Confirmed);
    }

    private function events(): QueryBuilder
    {
        return $this->scope->restrict($this->entityManager->createQueryBuilder()->select('e')->from(Event::class, 'e'), 'e');
    }
}
