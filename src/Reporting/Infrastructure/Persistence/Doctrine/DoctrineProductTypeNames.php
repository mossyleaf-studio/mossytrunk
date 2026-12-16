<?php

declare(strict_types=1);

namespace App\Reporting\Infrastructure\Persistence\Doctrine;

use App\Reporting\Application\ProductTypeNames;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Infrastructure\Persistence\Doctrine\SqlValue;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineProductTypeNames implements ProductTypeNames
{
    public function __construct(
        private Connection $connection,
        private WorkspaceContext $workspace,
    ) {
    }

    public function of(array $productIds): array
    {
        if ([] === $productIds) {
            return [];
        }

        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT p.id, t.name
                FROM product p
                JOIN product_type t ON t.id = p.type_id
                WHERE p.workspace_id = :workspace AND p.id IN (:ids)
                SQL,
            ['workspace' => $this->workspace->current()->id()->toRfc4122(), 'ids' => array_map(static fn (Ulid $id): string => $id->toRfc4122(), $productIds)],
            ['ids' => ArrayParameterType::STRING],
        );

        $names = [];
        foreach ($rows as $row) {
            $names[(string) Ulid::fromString(SqlValue::string($row['id']))] = SqlValue::string($row['name']);
        }

        return $names;
    }
}
