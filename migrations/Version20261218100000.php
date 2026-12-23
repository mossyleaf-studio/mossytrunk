<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218100000 extends AbstractMigration
{
    private const int TEXT_MAX_LENGTH = 255;

    public function getDescription(): string
    {
        return 'An external item key is the sha256 of its whole reference and variation';
    }

    public function up(Schema $schema): void
    {
        $keys = [];
        foreach ($this->uncutItems() as ['id' => $id, 'external_ref' => $ref, 'variation' => $variation]) {
            $keys[$id] = hash('sha256', self::plainKey($ref, $variation));
        }

        $this->addSql('UPDATE external_item SET item_key = rekeyed.value FROM jsonb_each_text(CAST(? AS jsonb)) AS rekeyed WHERE external_item.id = CAST(rekeyed.key AS uuid)', [json_encode((object) $keys, \JSON_THROW_ON_ERROR)]);
    }

    public function down(Schema $schema): void
    {
        foreach ($this->uncutItems() as ['id' => $id, 'external_ref' => $ref, 'variation' => $variation, 'item_key' => $key]) {
            if (1 === preg_match('/^[0-9a-f]{64}$/', $key)) {
                $this->addSql('UPDATE external_item SET item_key = ? WHERE id = ?', [mb_substr(self::plainKey($ref, $variation), 0, 300), $id]);
            }
        }
    }

    /**
     * @return list<array{id: string, item_key: string, external_ref: string, variation: ?string}>
     */
    private function uncutItems(): array
    {
        $items = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, item_key, external_ref, variation FROM external_item') as $row) {
            $ref = $row['external_ref'];
            $variation = $row['variation'];
            if (\is_string($row['id']) && \is_string($row['item_key']) && \is_string($ref) && (null === $variation || \is_string($variation)) && mb_strlen($ref) < self::TEXT_MAX_LENGTH && mb_strlen($variation ?? '') < self::TEXT_MAX_LENGTH) {
                $items[] = ['id' => $row['id'], 'item_key' => $row['item_key'], 'external_ref' => $ref, 'variation' => $variation];
            }
        }

        return $items;
    }

    private static function plainKey(string $ref, ?string $variation): string
    {
        return $ref.'|'.mb_strtolower(trim($variation ?? ''));
    }
}
