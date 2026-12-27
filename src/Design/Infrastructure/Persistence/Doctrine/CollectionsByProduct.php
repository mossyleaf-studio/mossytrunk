<?php

declare(strict_types=1);

namespace App\Design\Infrastructure\Persistence\Doctrine;

use App\Shared\Application\WorkspaceContext;
use App\Shared\Infrastructure\Persistence\Doctrine\SqlValue;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Ulid;

final readonly class CollectionsByProduct
{
    public function __construct(
        private Connection $connection,
        private WorkspaceContext $workspace,
    ) {
    }

    /**
     * @return array<string, array{id: string, name: string}> by product id
     */
    public function all(): array
    {
        $byProduct = [];
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT x.product_id, c.id, c.name
                FROM design d
                JOIN design_rendition x ON x.design_id = d.id
                JOIN design_collection c ON c.id = d.collection_id
                WHERE d.workspace_id = :workspace AND c.workspace_id = :workspace AND x.product_id IS NOT NULL
                SQL,
            ['workspace' => $this->workspace->current()->id()->toRfc4122()],
        );
        foreach ($rows as $row) {
            $byProduct[(string) Ulid::fromString(SqlValue::string($row['product_id']))] = ['id' => (string) Ulid::fromString(SqlValue::string($row['id'])), 'name' => SqlValue::string($row['name'])];
        }

        return $byProduct;
    }
}
