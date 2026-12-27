<?php

declare(strict_types=1);

namespace App\Stock\Infrastructure\Persistence\Doctrine;

use App\Product\Domain\Product;
use App\Shared\Domain\ItemKey;
use App\Shared\Infrastructure\Persistence\Doctrine\WorkspaceScope;
use App\Stock\Domain\LotOrigin;
use App\Stock\Domain\StockItem;
use App\Stock\Domain\StockLot;
use App\Stock\Domain\StockRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineStockRepository implements StockRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceScope $scope,
    ) {
    }

    public function remove(StockItem $item): void
    {
        $this->entityManager->remove($item);
    }

    public function for(Product $product, ?string $variant): StockItem
    {
        $variant = $product->sellable($variant)->variant;
        $item = $this->find($product->id(), $variant);
        if (null === $item) {
            $item = StockItem::open($product, $variant);
            $this->entityManager->persist($item);
        }

        return $item;
    }

    public function forEach(array $wanted): array
    {
        $known = [];
        foreach ($this->ofProducts(array_map(static fn (array $pair): Ulid => $pair[0]->id(), $wanted)) as $ofProduct) {
            foreach ($ofProduct as $item) {
                $known[new ItemKey($item->product()->id(), $item->variant())->signature()] = $item;
            }
        }

        $items = [];
        foreach ($wanted as [$product, $variant]) {
            $variant = $product->sellable($variant)->variant;
            $key = new ItemKey($product->id(), $variant)->signature();
            if (!isset($known[$key])) {
                $known[$key] = StockItem::open($product, $variant);
                $this->entityManager->persist($known[$key]);
            }
            $items[] = $known[$key];
        }

        return $items;
    }

    public function find(Ulid $productId, ?string $variant): ?StockItem
    {
        $wanted = new ItemKey($productId, $variant);
        foreach ($this->entityManager->getUnitOfWork()->getIdentityMap()[StockItem::class] ?? [] as $known) {
            if ($known instanceof StockItem && new ItemKey($known->product()->id(), $known->variant())->equals($wanted)) {
                return $known;
            }
        }

        $query = $this->items()
            ->andWhere('p.id = :product')
            ->setParameter('product', $productId, UlidType::NAME);
        if (null === $variant) {
            $query->andWhere('s.variant IS NULL');
        } else {
            $query->andWhere('s.variant = :variant')->setParameter('variant', $variant);
        }

        $result = $query->getQuery()->getOneOrNullResult();

        return $result instanceof StockItem ? $result : null;
    }

    public function ofProduct(Ulid $productId): array
    {
        return $this->items()
            ->andWhere('p.id = :product')
            ->setParameter('product', $productId, UlidType::NAME)
            ->getQuery()
            ->getResult();
    }

    public function ofProducts(array $productIds): array
    {
        if ([] === $productIds) {
            return [];
        }

        $items = $this->items()
            ->andWhere('p.id IN (:products)')
            ->setParameter('products', array_map(static fn (Ulid $id): string => $id->toRfc4122(), $productIds), ArrayParameterType::STRING)
            ->getQuery()
            ->getResult();

        $byProduct = [];
        foreach ($items as $item) {
            $byProduct[(string) $item->product()->id()][] = $item;
        }

        return $byProduct;
    }

    public function receivedFrom(Ulid $supplierOrderId): array
    {
        return $this->items()
            ->andWhere('EXISTS (SELECT 1 FROM '.StockLot::class.' r WHERE r.item = s AND r.sourceId = :order AND r.origin = :origin)')
            ->setParameter('order', $supplierOrderId, UlidType::NAME)
            ->setParameter('origin', LotOrigin::SupplierOrder->value)
            ->getQuery()
            ->getResult();
    }

    public function all(): array
    {
        return $this->items()->getQuery()->getResult();
    }

    public function byProduct(): array
    {
        $byProduct = [];
        foreach ($this->all() as $item) {
            $byProduct[(string) $item->product()->id()][] = $item;
        }

        return $byProduct;
    }

    private function items(): QueryBuilder
    {
        return $this->scope->restrict($this->entityManager->createQueryBuilder()->select('s', 'l', 'p')->from(StockItem::class, 's'), 's')
            ->join('s.product', 'p')
            ->leftJoin('s.lots', 'l');
    }
}
