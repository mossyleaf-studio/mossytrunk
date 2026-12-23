<?php

declare(strict_types=1);

namespace App\Product\Infrastructure\Persistence\Doctrine;

use App\Product\Application\Variants\VariantHistory;
use App\Shared\Application\WorkspaceContext;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineVariantHistory implements VariantHistory
{
    private const array TABLES = ['order_line', 'stock_item', 'supplier_order_line'];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceContext $workspace,
    ) {
    }

    public function holds(array $productIds, string $variant): bool
    {
        $found = array_map(static fn (string $table): string => \sprintf('EXISTS (SELECT 1 FROM %s WHERE product_id IN (SELECT id FROM product WHERE workspace_id = :workspace AND id IN (:products)) AND LOWER(variant) = LOWER(:variant))', $table), self::TABLES);

        return (bool) $this->entityManager->getConnection()->fetchOne(
            'SELECT '.implode(' OR ', $found),
            ['workspace' => $this->workspace->current()->id()->toRfc4122(), 'variant' => $variant, 'products' => array_map(static fn (Ulid $id): string => $id->toRfc4122(), $productIds)],
            ['products' => ArrayParameterType::STRING],
        );
    }
}
