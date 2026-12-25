<?php

declare(strict_types=1);

namespace App\Order\Infrastructure\Persistence\Doctrine;

use App\Order\Domain\Order;
use App\Order\Domain\OrderLine;
use App\Order\Domain\OrderRepository;
use App\Order\Domain\OrderSupply;
use App\Shared\Domain\Exception\NotFound;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineOrderRepository implements OrderRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function add(Order $order): void
    {
        $this->entityManager->persist($order);
    }

    public function remove(Order $order): void
    {
        $this->entityManager->remove($order);
    }

    public function get(Ulid $id): Order
    {
        return $this->scope->get(Order::class, $id, 'order');
    }

    public function getByReference(string $reference): Order
    {
        return $this->scope->findOneBy(Order::class, ['reference' => $reference]) ?? throw new NotFound('order', $reference);
    }

    public function getMany(array $ids): array
    {
        $query = $this->scope->restrict($this->entityManager->createQueryBuilder()->select('o')->from(Order::class, 'o'), 'o')
            ->andWhere('o.id IN (:ids)')
            ->setParameter('ids', array_map(static fn (Ulid $id): string => $id->toRfc4122(), $ids), ArrayParameterType::STRING)
            ->getQuery();

        $found = [];
        foreach ($this->loaded($query, 'lines', 'supplies', 'importedSales') as $order) {
            $found[(string) $order->id()] = $order;
        }

        return array_map(static fn (Ulid $id): Order => $found[(string) $id] ?? throw new NotFound('order', (string) $id), $ids);
    }

    public function mergeCandidatesOf(Order $order): array
    {
        $query = $this->orders($order->eventId())
            ->andWhere("o.lifecycle.status = 'open'")
            ->andWhere('o.source = :source')
            ->andWhere('o.id != :order')
            ->setParameter('source', $order->source())
            ->setParameter('order', $order->id(), UlidType::NAME);

        if (null === $order->eventId()) {
            $query->andWhere('o.eventId IS NULL');
        }

        return $this->loaded($query->getQuery(), 'lines', 'importedSales');
    }

    public function selling(Ulid $productId): array
    {
        return $this->scope->restrict($this->entityManager->createQueryBuilder()->select('o', 'l')->from(Order::class, 'o'), 'o')
            ->join('o.lines', 'l')
            ->andWhere('o.id IN (SELECT IDENTITY(s.order) FROM '.OrderLine::class.' s WHERE s.productId = :product)')
            ->setParameter('product', $productId, UlidType::NAME)
            ->getQuery()
            ->getResult();
    }

    public function placedAt(Ulid $eventId): array
    {
        return $this->loaded($this->orders($eventId)->getQuery(), 'lines', 'supplies');
    }

    public function missingCostsOf(array $productIds): array
    {
        return $this->scope->restrict($this->entityManager->createQueryBuilder()->select('o', 'l')->from(Order::class, 'o'), 'o')
            ->join('o.lines', 'l')
            ->andWhere('o.id IN (SELECT IDENTITY(s.order) FROM '.OrderLine::class.' s WHERE s.productId IN (:products) AND s.costCents IS NULL)')
            ->setParameter('products', array_map(static fn (Ulid $id): string => $id->toRfc4122(), $productIds), ArrayParameterType::STRING)
            ->getQuery()
            ->getResult();
    }

    public function sells(Ulid $productId): bool
    {
        return null !== $this->scope->restrict($this->entityManager->createQueryBuilder()->select('o.id')->from(Order::class, 'o'), 'o')
            ->join('o.lines', 'l')
            ->andWhere('l.productId = :product')
            ->setParameter('product', $productId, UlidType::NAME)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function using(Ulid $supplyId): array
    {
        return $this->scope->restrict($this->entityManager->createQueryBuilder()->select('o', 's')->from(Order::class, 'o'), 'o')
            ->join('o.supplies', 's')
            ->andWhere('o.id IN (SELECT IDENTITY(u.order) FROM '.OrderSupply::class.' u WHERE u.itemKey.productId = :supply)')
            ->setParameter('supply', $supplyId, UlidType::NAME)
            ->getQuery()
            ->getResult();
    }

    public function withRuleDiscounts(): array
    {
        $ids = $this->entityManager->getConnection()->fetchFirstColumn(
            <<<'SQL'
                SELECT id
                FROM "order"
                WHERE workspace_id = :workspace
                    AND jsonb_path_exists(applied_discounts, '$[*] ? (@.ruleId.type() == "string" && !exists(@.manual) && (!exists(@.covers) || @.covers.size() == 0))')
                ORDER BY id
                SQL,
            ['workspace' => $this->scope->workspace()->id()->toRfc4122()],
        );

        return [] === $ids ? [] : $this->getMany(array_map(static fn (mixed $id): Ulid => Ulid::fromString(\is_string($id) ? $id : ''), $ids));
    }

    private function orders(?Ulid $eventId): QueryBuilder
    {
        $query = $this->scope->restrict($this->entityManager->createQueryBuilder()->select('o')->from(Order::class, 'o'), 'o')
            ->orderBy('o.placedAt', \SortDirection::Descending)
            ->addOrderBy('o.id', \SortDirection::Descending);

        if (null !== $eventId) {
            $query->andWhere('o.eventId = :event')->setParameter('event', $eventId, UlidType::NAME);
        }

        return $query;
    }

    /**
     * @param Query<null, Order> $query
     *
     * @return list<Order>
     */
    private function loaded(Query $query, string ...$collections): array
    {
        foreach ($collections as $collection) {
            $query->setFetchMode(Order::class, $collection, ClassMetadata::FETCH_EAGER);
        }

        return $query->getResult();
    }
}
