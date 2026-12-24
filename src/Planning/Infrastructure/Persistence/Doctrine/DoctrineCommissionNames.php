<?php

declare(strict_types=1);

namespace App\Planning\Infrastructure\Persistence\Doctrine;

use App\Planning\Application\CommissionNames;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Infrastructure\Persistence\Doctrine\SqlValue;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Ulid;

final readonly class DoctrineCommissionNames implements CommissionNames
{
    public function __construct(
        private Connection $connection,
        private WorkspaceContext $workspace,
    ) {
    }

    public function of(array $ids): array
    {
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT c.id, c.title, cu.name AS customer_name
                FROM commission c
                JOIN customer cu ON cu.id = c.customer_id
                WHERE c.workspace_id = :workspace AND c.id IN (:ids)
                SQL,
            ['workspace' => $this->workspace->current()->id()->toRfc4122(), 'ids' => array_map(static fn (Ulid $id): string => $id->toRfc4122(), $ids)],
            ['ids' => ArrayParameterType::STRING],
        );
        $names = [];
        foreach ($rows as $row) {
            $names[(string) SqlValue::ulid($row['id'])] = ['title' => SqlValue::string($row['title']), 'customer' => SqlValue::string($row['customer_name'])];
        }

        return $names;
    }
}
