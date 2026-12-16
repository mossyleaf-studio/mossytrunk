<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use App\Domain\Order\Order;
use App\Domain\Order\OrderCounts;
use App\Domain\Shared\DateRange;
use App\Infrastructure\Persistence\Doctrine\Reporting\SalePeriodBounds;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineOrderCounts implements OrderCounts
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function countWithoutEventOn(Ulid $channelId): int
    {
        return (int) $this->scope->restrict($this->entityManager->createQueryBuilder()->select('COUNT(o.id)')->from(Order::class, 'o'), 'o')
            ->andWhere('o.channelId = :channel')
            ->andWhere('o.eventId IS NULL')
            ->setParameter('channel', $channelId, UlidType::NAME)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countOutside(Ulid $eventId, DateRange $period): int
    {
        [$from, $until] = SalePeriodBounds::of($period);

        return (int) $this->scope->restrict($this->entityManager->createQueryBuilder()->select('COUNT(o.id)')->from(Order::class, 'o'), 'o')
            ->andWhere('o.eventId = :event')
            ->andWhere('o.placedAt < :from OR o.placedAt >= :until')
            ->setParameter('event', $eventId, UlidType::NAME)
            ->setParameter('from', $from, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('until', $until, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
