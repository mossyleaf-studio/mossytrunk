<?php

declare(strict_types=1);

namespace App\Product\Infrastructure\Persistence\Doctrine;

use App\Product\Application\Variants\VariantHistory;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Domain\VariantLabel;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineVariantHistory implements VariantHistory
{
    private const array TABLES = ['order_line', 'stock_item', 'supplier_order_line', 'order_supply'];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private WorkspaceContext $workspace,
    ) {
    }

    public function holds(array $productIds, string $option, bool $aloneIsFormat = false): bool
    {
        $alone = $aloneIsFormat ? '' : 'LOWER(variant) = LOWER(:variant) OR ';
        $found = array_map(static fn (string $table): string => \sprintf('EXISTS (SELECT 1 FROM %s WHERE product_id IN (SELECT id FROM product WHERE workspace_id = :workspace AND id IN (:products)) AND (%s right(LOWER(variant), char_length(CAST(:suffix AS text))) = LOWER(:suffix)))', $table, $alone), self::TABLES);

        return (bool) $this->entityManager->getConnection()->fetchOne(
            'SELECT '.implode(' OR ', $found),
            [
                'workspace' => $this->workspace->current()->id()->toRfc4122(),
                'variant' => $option,
                'suffix' => VariantLabel::optionSuffix($option),
                'products' => array_map(static fn (Ulid $id): string => $id->toRfc4122(), $productIds),
            ],
            ['products' => ArrayParameterType::STRING],
        );
    }
}
