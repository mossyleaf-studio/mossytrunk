<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223140000 extends AbstractMigration
{
    private const string FORMATS = <<<'SQL'
        CREATE TEMPORARY TABLE product_format ON COMMIT DROP AS
        SELECT DISTINCT ON (p.id, LOWER(held.format)) p.id AS product_id, held.format, p.category_id, p.kind, p.archived_at, p.selling_price_cents
        FROM product p
        JOIN category c ON c.id = p.category_id
        CROSS JOIN LATERAL json_array_elements_text(p.variants) WITH ORDINALITY AS v(label, position)
        CROSS JOIN LATERAL (
            SELECT CASE
                WHEN strpos(v.label, ' · ') > 0 THEN split_part(v.label, ' · ', 1)
                WHEN EXISTS (SELECT 1 FROM json_array_elements_text(c.variants) AS f(format) WHERE LOWER(TRIM(f.format)) = LOWER(TRIM(v.label))) THEN v.label
            END AS format
        ) AS held
        WHERE held.format IS NOT NULL
        ORDER BY p.id, LOWER(held.format), v.position
        SQL;

    public function getDescription(): string
    {
        return 'Each format of a product has its own selling price, history and channel prices; a category holds its usual prices';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE category ADD usual_prices JSON DEFAULT '[]' NOT NULL");
        $this->addSql("ALTER TABLE product_selling_price ADD format VARCHAR(255) DEFAULT '' NOT NULL");
        $this->addSql("ALTER TABLE product_channel_price ADD format VARCHAR(255) DEFAULT '' NOT NULL");
        $this->addSql('DROP INDEX product_channel_price_unique');
        $this->addSql('CREATE UNIQUE INDEX product_channel_price_unique ON product_channel_price (product_id, channel_id, format)');
        $this->addSql(self::FORMATS);
        $this->addSql(<<<'SQL'
            WITH moved AS (
                DELETE FROM product_selling_price WHERE format = '' AND product_id IN (SELECT product_id FROM product_format)
                RETURNING id, product_id, price_cents, since
            )
            INSERT INTO product_selling_price (id, product_id, price_cents, since, format)
            SELECT (substr(replace(h.id::text, '-', ''), 1, 12) || substr(md5(LOWER(f.format)), 1, 8) || substr(replace(h.id::text, '-', ''), 21, 12))::uuid,
                   h.product_id, h.price_cents, h.since, f.format
            FROM moved h
            JOIN product_format f ON f.product_id = h.product_id
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO product_channel_price (id, product_id, channel_id, price_cents, format)
            SELECT gen_random_uuid(), c.product_id, c.channel_id, c.price_cents, f.format
            FROM product_channel_price c
            JOIN product_format f ON f.product_id = c.product_id
            WHERE c.format = ''
            SQL);
        $this->addSql("DELETE FROM product_channel_price WHERE format = '' AND product_id IN (SELECT product_id FROM product_format)");
        $this->addSql(<<<'SQL'
            WITH priced AS (
                SELECT f.category_id, f.format, f.selling_price_cents
                FROM product_format f
                WHERE f.kind = 'article' AND f.archived_at IS NULL
                UNION ALL
                SELECT p.category_id, '', p.selling_price_cents
                FROM product p
                JOIN category c ON c.id = p.category_id
                WHERE p.kind = 'article' AND p.archived_at IS NULL AND json_array_length(c.variants) = 0
            ),
            listed AS (
                SELECT c.id AS category_id, f.format, f.position
                FROM category c
                CROSS JOIN LATERAL json_array_elements_text(c.variants) WITH ORDINALITY AS f(format, position)
                UNION ALL
                SELECT c.id, '', 1 FROM category c WHERE json_array_length(c.variants) = 0
            ),
            usual AS (
                SELECT l.category_id, l.format, l.position, COALESCE(
                    (SELECT MIN(p.selling_price_cents) FROM priced p WHERE p.category_id = l.category_id AND LOWER(p.format) = LOWER(l.format) HAVING COUNT(DISTINCT p.selling_price_cents) = 1),
                    (SELECT d.selling_price_cents FROM format d WHERE d.category_id = l.category_id AND LOWER(d.name) = LOWER(l.format))
                ) AS price_cents
                FROM listed l
            )
            UPDATE category c SET usual_prices = prices.value
            FROM (SELECT category_id, json_object_agg(format, price_cents ORDER BY position) AS value FROM usual WHERE price_cents IS NOT NULL GROUP BY category_id) AS prices
            WHERE c.id = prices.category_id
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TEMPORARY TABLE kept_format ON COMMIT DROP AS
            SELECT DISTINCT ON (h.product_id) h.product_id, h.format
            FROM product_selling_price h
            JOIN product p ON p.id = h.product_id
            WHERE h.format <> ''
            ORDER BY h.product_id, (h.price_cents = p.selling_price_cents) DESC, h.since DESC, h.format
            SQL);
        foreach (['product_selling_price', 'product_channel_price'] as $table) {
            $this->addSql(\sprintf('DELETE FROM %s r USING kept_format k WHERE r.product_id = k.product_id AND r.format <> k.format', $table));
        }
        $this->addSql('DROP INDEX product_channel_price_unique');
        $this->addSql('ALTER TABLE product_channel_price DROP format');
        $this->addSql('CREATE UNIQUE INDEX product_channel_price_unique ON product_channel_price (product_id, channel_id)');
        $this->addSql('ALTER TABLE product_selling_price DROP format');
        $this->addSql('ALTER TABLE category DROP usual_prices');
    }
}
