<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223150000 extends AbstractMigration
{
    private const string FLATTENED = <<<'SQL'
        CREATE TEMPORARY TABLE flattened_category ON COMMIT DROP AS
        SELECT c.id, c.archived_variants, COALESCE(
            (SELECT MIN(value::int) FROM json_each_text(CASE WHEN json_typeof(c.usual_prices) = 'object' THEN c.usual_prices ELSE '{}'::json END)),
            (SELECT MIN(f.selling_price_cents) FROM format f WHERE f.category_id = c.id)
        ) AS usual
        FROM category c
        WHERE (SELECT COUNT(DISTINCT LOWER(TRIM(v.label))) FROM json_array_elements_text(c.variants) AS v(label) WHERE LOWER(TRIM(v.label)) IN ('vert', 'rouge')) = 2
        SQL;

    private const string KEPT_PRICES = <<<'SQL'
        CREATE TEMPORARY TABLE kept_price ON COMMIT DROP AS
        SELECT DISTINCT ON (latest.product_id) latest.product_id, latest.format
        FROM (
            SELECT DISTINCT ON (h.product_id, h.format) h.product_id, h.format, h.price_cents
            FROM product_selling_price h
            JOIN product p ON p.id = h.product_id
            JOIN flattened_category c ON c.id = p.category_id
            WHERE h.format <> ''
            ORDER BY h.product_id, h.format, h.since DESC, h.id DESC
        ) AS latest
        ORDER BY latest.product_id, latest.price_cents, latest.format
        SQL;

    public function getDescription(): string
    {
        return 'A design declares its variants and is declined onto a category; formats and adaptations go away';
    }

    public function up(Schema $schema): void
    {
        $twice = $this->connection->fetchOne(<<<'SQL'
            SELECT d.name FROM design_rendition x
            JOIN format f ON f.id = x.format_id
            JOIN design d ON d.id = x.design_id
            GROUP BY d.id, d.name, f.category_id
            HAVING COUNT(*) > 1
            LIMIT 1
            SQL);
        $this->abortIf(false !== $twice, \sprintf('The design "%s" has two renditions in one category: withdraw one of them, then migrate again.', \is_string($twice) ? $twice : ''));

        $this->addSql("ALTER TABLE design ADD variants JSON DEFAULT '[]' NOT NULL");
        $this->addSql("ALTER TABLE design ADD archived_variants JSON DEFAULT '[]' NOT NULL");
        $this->addSql("ALTER TABLE product ADD archived_variants JSON DEFAULT '[]' NOT NULL");
        $this->addSql('ALTER TABLE design_rendition ADD category_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE design_rendition ADD prices JSON DEFAULT NULL');
        $this->addSql('UPDATE design_rendition x SET category_id = f.category_id FROM format f WHERE f.id = x.format_id');
        $this->flattenCategories();
        $this->declareDesignVariants();
        $this->addSql(<<<'SQL'
            UPDATE design_rendition x SET prices = COALESCE(
                (SELECT json_object_agg(held.format, x.selling_price_cents) FROM (
                    SELECT DISTINCT f.format
                    FROM category c
                    CROSS JOIN LATERAL json_array_elements_text(c.variants) AS f(format)
                    CROSS JOIN LATERAL json_array_elements_text(x.variants) AS v(label)
                    WHERE c.id = x.category_id AND LOWER(TRIM(split_part(v.label, ' · ', 1))) = LOWER(TRIM(f.format))
                ) AS held),
                json_build_object('', x.selling_price_cents)
            )
            SQL);
        $this->addSql('DROP TABLE flattened_category');
        $this->addSql('ALTER TABLE design_rendition ALTER category_id SET NOT NULL');
        $this->addSql('ALTER TABLE design_rendition ALTER prices SET NOT NULL');
        $this->addSql('ALTER TABLE design_rendition ADD CONSTRAINT FK_8C9047E12469DE2 FOREIGN KEY (category_id) REFERENCES category (id)');
        $this->addSql('CREATE INDEX IDX_8C9047E12469DE2 ON design_rendition (category_id)');
        $this->addSql('ALTER TABLE design_rendition DROP format_id, DROP variants, DROP selling_price_cents, DROP adaptations, DROP done_adaptations');
        $this->addSql('DROP TABLE format');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE TABLE format (id UUID NOT NULL, name VARCHAR(255) NOT NULL, variants JSON NOT NULL, adaptations JSON NOT NULL, selling_price_cents INT NOT NULL, workspace_id UUID NOT NULL, category_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX format_workspace_name ON format (workspace_id, name)');
        $this->addSql('CREATE INDEX IDX_DEBA72DF82D40A1F ON format (workspace_id)');
        $this->addSql('CREATE INDEX IDX_DEBA72DF12469DE2 ON format (category_id)');
        $this->addSql('ALTER TABLE format ADD CONSTRAINT FK_DEBA72DF82D40A1F FOREIGN KEY (workspace_id) REFERENCES workspace (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE format ADD CONSTRAINT FK_DEBA72DF12469DE2 FOREIGN KEY (category_id) REFERENCES category (id)');
        $this->addSql(<<<'SQL'
            INSERT INTO format (id, name, variants, adaptations, selling_price_cents, workspace_id, category_id)
            SELECT c.id, c.name, c.variants, '[]', 0, c.workspace_id, c.id
            FROM category c
            WHERE EXISTS (SELECT 1 FROM design_rendition x WHERE x.category_id = c.id)
            SQL);
        $this->addSql('ALTER TABLE design_rendition ADD format_id UUID DEFAULT NULL');
        $this->addSql("ALTER TABLE design_rendition ADD variants JSON DEFAULT '[]' NOT NULL");
        $this->addSql('ALTER TABLE design_rendition ADD selling_price_cents INT DEFAULT 0 NOT NULL');
        $this->addSql("ALTER TABLE design_rendition ADD adaptations JSON DEFAULT '[]' NOT NULL");
        $this->addSql("ALTER TABLE design_rendition ADD done_adaptations JSON DEFAULT '[]' NOT NULL");
        $this->addSql(<<<'SQL'
            UPDATE design_rendition x SET
                format_id = x.category_id,
                variants = COALESCE((SELECT json_agg(p.key) FROM json_each_text(x.prices) AS p WHERE p.key <> ''), '[]'::json),
                selling_price_cents = COALESCE((SELECT MIN(p.value::int) FROM json_each_text(x.prices) AS p), 0)
            SQL);
        $this->addSql('ALTER TABLE design_rendition ALTER format_id SET NOT NULL');
        foreach (['variants', 'selling_price_cents', 'adaptations', 'done_adaptations'] as $column) {
            $this->addSql(\sprintf('ALTER TABLE design_rendition ALTER %s DROP DEFAULT', $column));
        }
        $this->addSql('ALTER TABLE design_rendition ADD CONSTRAINT FK_8C9047ED629F605 FOREIGN KEY (format_id) REFERENCES format (id)');
        $this->addSql('CREATE INDEX IDX_8C9047ED629F605 ON design_rendition (format_id)');
        $this->addSql('ALTER TABLE design_rendition DROP category_id, DROP prices');
        $this->addSql('ALTER TABLE design DROP variants, DROP archived_variants');
        $this->addSql('ALTER TABLE product DROP archived_variants');
    }

    private function flattenCategories(): void
    {
        $this->addSql(self::FLATTENED);
        $this->addSql(self::KEPT_PRICES);
        $this->addSql(<<<'SQL'
            DELETE FROM product_channel_price c USING kept_price k
            WHERE c.product_id = k.product_id AND c.id <> (
                SELECT x.id FROM product_channel_price x
                WHERE x.product_id = c.product_id AND x.channel_id = c.channel_id
                ORDER BY (x.format = k.format) DESC, x.format, x.id LIMIT 1
            )
            SQL);
        $this->addSql("UPDATE product_channel_price SET format = '' WHERE product_id IN (SELECT product_id FROM kept_price)");
        $this->addSql('DELETE FROM product_selling_price h USING kept_price k WHERE h.product_id = k.product_id AND h.format <> k.format');
        $this->addSql("UPDATE product_selling_price SET format = '' WHERE product_id IN (SELECT product_id FROM kept_price)");
        $this->addSql('DROP TABLE kept_price');
        $this->addSql('UPDATE product p SET archived_variants = c.archived_variants FROM flattened_category c WHERE c.id = p.category_id');
        $this->addSql(<<<'SQL'
            UPDATE category c SET variants = '[]', archived_variants = '[]',
                usual_prices = CASE WHEN f.usual IS NULL THEN '[]'::json ELSE json_build_object('', f.usual) END
            FROM flattened_category f WHERE f.id = c.id
            SQL);
    }

    private function declareDesignVariants(): void
    {
        $this->addSql(<<<'SQL'
            UPDATE design d SET variants = declared.labels
            FROM (
                SELECT design_id, json_agg(label ORDER BY created_at, rendition_id, position) AS labels
                FROM (
                    SELECT DISTINCT ON (x.design_id, LOWER(held.part)) x.design_id, held.part AS label, x.created_at, x.id AS rendition_id, v.position
                    FROM design_rendition x
                    JOIN category c ON c.id = x.category_id
                    LEFT JOIN product p ON p.id = x.product_id
                    CROSS JOIN LATERAL json_array_elements_text(COALESCE(p.variants, x.variants)) WITH ORDINALITY AS v(label, position)
                    CROSS JOIN LATERAL (
                        SELECT CASE
                            WHEN strpos(v.label, ' · ') > 0 THEN split_part(v.label, ' · ', 2)
                            WHEN NOT EXISTS (SELECT 1 FROM json_array_elements_text(c.variants) AS f(format) WHERE LOWER(TRIM(f.format)) = LOWER(TRIM(v.label))) THEN v.label
                        END AS part
                    ) AS held
                    WHERE held.part IS NOT NULL
                    ORDER BY x.design_id, LOWER(held.part), x.created_at, x.id, v.position
                ) AS first
                GROUP BY design_id
            ) AS declared
            WHERE d.id = declared.design_id
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE design d SET archived_variants = COALESCE((
                SELECT json_agg(v.label ORDER BY v.position)
                FROM json_array_elements_text(d.variants) WITH ORDINALITY AS v(label, position)
                WHERE EXISTS (
                    SELECT 1 FROM design_rendition x
                    JOIN flattened_category c ON c.id = x.category_id
                    CROSS JOIN LATERAL json_array_elements_text(c.archived_variants) AS a(label)
                    WHERE x.design_id = d.id AND LOWER(a.label) = LOWER(v.label)
                )
            ), '[]'::json)
            SQL);
    }
}
