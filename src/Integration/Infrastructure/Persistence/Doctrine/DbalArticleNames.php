<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure\Persistence\Doctrine;

use App\Integration\Application\ArticleNames;
use App\Shared\Application\WorkspaceContext;
use App\Shared\Infrastructure\Persistence\Doctrine\SqlValue;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Ulid;

final readonly class DbalArticleNames implements ArticleNames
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
                SELECT p.id, CASE WHEN t.prefixes_names THEN t.name || ' ' || p.name ELSE p.name END AS display_name
                FROM product p
                JOIN product_type t ON t.id = p.type_id
                WHERE p.workspace_id = :workspace AND p.kind = 'article' AND p.id IN (:ids)
                SQL,
            ['workspace' => $this->workspace->current()->id()->toRfc4122(), 'ids' => array_map(static fn (Ulid $id): string => $id->toRfc4122(), $productIds)],
            ['ids' => ArrayParameterType::STRING],
        );

        $names = [];
        foreach ($rows as $row) {
            $names[(string) Ulid::fromString(SqlValue::string($row['id']))] = SqlValue::string($row['display_name']);
        }

        return $names;
    }
}
