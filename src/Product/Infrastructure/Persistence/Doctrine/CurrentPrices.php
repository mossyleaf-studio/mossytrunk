<?php

declare(strict_types=1);

namespace App\Product\Infrastructure\Persistence\Doctrine;

use App\Shared\Application\WorkspaceContext;
use App\Shared\Infrastructure\Persistence\Doctrine\SqlValue;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Ulid;

final readonly class CurrentPrices
{
    public function __construct(
        private Connection $connection,
        private WorkspaceContext $workspace,
    ) {
    }

    /**
     * @return array<string, array<string, int>> cents by lowercase format ('' without formats), by product id
     */
    public function own(): array
    {
        return $this->byProduct(
            <<<'SQL'
                SELECT DISTINCT ON (h.product_id, LOWER(h.format)) h.product_id, LOWER(h.format) AS format, h.price_cents
                FROM product_selling_price h
                JOIN product p ON p.id = h.product_id
                WHERE p.workspace_id = :workspace
                ORDER BY h.product_id, LOWER(h.format), h.since DESC, h.id DESC
                SQL,
        );
    }

    /**
     * @return array<string, array<string, int>> cents by lowercase format ('' without formats), by product id
     */
    public function onChannel(Ulid $channelId): array
    {
        return $this->byProduct(
            <<<'SQL'
                SELECT c.product_id, LOWER(c.format) AS format, c.price_cents
                FROM product_channel_price c
                JOIN product p ON p.id = c.product_id
                WHERE p.workspace_id = :workspace AND c.channel_id = :channel
                SQL,
            ['channel' => $channelId->toRfc4122()],
        );
    }

    /**
     * @return array<string, array<string, array<string, int>>> cents by channel id, by lowercase format ('' without formats), by product id
     */
    public function onEveryChannel(): array
    {
        $byProduct = [];
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT c.product_id, c.channel_id, LOWER(c.format) AS format, c.price_cents
                FROM product_channel_price c
                JOIN product p ON p.id = c.product_id
                WHERE p.workspace_id = :workspace
                SQL,
            ['workspace' => $this->workspace->current()->id()->toRfc4122()],
        );
        foreach ($rows as $row) {
            $byProduct[SqlValue::string($row['product_id'])][SqlValue::string($row['format'])][(string) Ulid::fromString(SqlValue::string($row['channel_id']))] = SqlValue::int($row['price_cents']);
        }

        return $byProduct;
    }

    /**
     * @param array<string, string> $parameters
     *
     * @return array<string, array<string, int>>
     */
    private function byProduct(string $sql, array $parameters = []): array
    {
        $byProduct = [];
        foreach ($this->connection->fetchAllAssociative($sql, ['workspace' => $this->workspace->current()->id()->toRfc4122(), ...$parameters]) as $row) {
            $byProduct[SqlValue::string($row['product_id'])][SqlValue::string($row['format'])] = SqlValue::int($row['price_cents']);
        }

        return $byProduct;
    }
}
