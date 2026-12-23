<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\Uid\Ulid;

final class Version20261223120000 extends AbstractMigration
{
    private const array COLOURS = ['vert', 'rouge'];

    private const array LABELLED_TABLES = ['order_line', 'order_supply', 'stock_item', 'stock_check_line', 'supplier_order_line', 'external_item_component'];

    /** @var array<string, array{id: string, adaptations: string}> */
    private array $formatsByLabel = [];

    /** @var list<array<string, mixed>> */
    private array $formats = [];

    public function getDescription(): string
    {
        return 'Variant labels other than the colours become the format of their product; a discount condition can target a format';
    }

    public function up(Schema $schema): void
    {
        $this->formatsByLabel = [];
        $this->formats = $this->connection->fetchAllAssociative('SELECT id, workspace_id, category_id, name, variants, adaptations, selling_price_cents FROM format ORDER BY id');
        $products = $this->productsWithAFormat();

        $this->addSql('ALTER TABLE discount_condition_target ADD format_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE discount_condition_target ADD CONSTRAINT FK_DED870C7D629F605 FOREIGN KEY (format_id) REFERENCES format (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_DED870C7D629F605 ON discount_condition_target (format_id)');
        $this->addSql('ALTER TABLE product ADD former_variant VARCHAR(100) DEFAULT NULL');

        $this->keepColoursOnDesigns($products);
        $this->splitFormats();
        foreach ($products as $product) {
            $this->giveFormat($product);
        }
        $this->forgetLabels(array_keys($products));
        $this->retargetConditions();
        $this->emptyCategoryLists($products);
        $this->dropSplitFormats();

        $this->addSql('ALTER TABLE format DROP variants');
        $this->addSql('ALTER TABLE design_rendition DROP variants');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('The labels turned into formats cannot be written back: restore the backup.');
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function productsWithAFormat(): array
    {
        $history = [];
        $union = implode(' UNION ', array_map(static fn (string $table): string => \sprintf('SELECT product_id, variant FROM %s WHERE variant IS NOT NULL', $table), [...self::LABELLED_TABLES, 'discount_condition_target']));
        foreach ($this->connection->fetchAllAssociative($union) as $row) {
            $history[$row['product_id']][] = $row['variant'];
        }

        $products = [];
        $articles = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT p.id, p.workspace_id, p.category_id, p.reference, p.name, p.variants, p.selling_price_cents, p.created_at, c.name AS category
            FROM product p JOIN category c ON c.id = p.category_id
            WHERE p.kind = 'article'
            ORDER BY p.id
            SQL);
        foreach ($articles as $article) {
            $labels = [];
            foreach ([...$this->labels($article['variants']), ...($history[$article['id']] ?? [])] as $label) {
                $labels[$this->key($label)] ??= $label;
            }
            $formats = array_diff_key($labels, array_flip(self::COLOURS));
            if ([] === $formats) {
                continue;
            }
            $this->abortIf(\count($labels) > 1, \sprintf('Product %s « %s » holds two formats, or a format and a colour (%s): nothing was changed, split it by hand first.', $article['reference'], $article['name'], implode(', ', $labels)));
            $products[$article['id']] = [...$article, 'label' => array_first($formats)];
        }

        return $products;
    }

    /**
     * @param array<string, array<string, mixed>> $products
     */
    private function keepColoursOnDesigns(array $products): void
    {
        $designs = [];
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT r.design_id, p.id AS product_id, p.variants
            FROM design_rendition r JOIN product p ON p.id = r.product_id
            WHERE p.kind = 'article'
            ORDER BY r.created_at, r.id
            SQL);
        foreach ($rows as $row) {
            if (isset($products[$row['product_id']])) {
                continue;
            }
            foreach ($this->labels($row['variants']) as $label) {
                $designs[$row['design_id']][$this->key($label)] ??= $label;
            }
        }
        foreach ($designs as $design => $labels) {
            $this->addSql('UPDATE design SET variants = :variants WHERE id = :id AND CAST(variants AS text) = \'[]\'', ['variants' => $this->json(array_values($labels)), 'id' => $design]);
        }
    }

    private function splitFormats(): void
    {
        foreach ($this->formats as $format) {
            if (!$this->holdsSeveral($format)) {
                continue;
            }
            $category = $this->connection->fetchAssociative('SELECT id, name, workspace_id FROM category WHERE id = ?', [$format['category_id']]);
            foreach ($this->labels($format['variants']) as $label) {
                if (!\in_array($this->key($label), self::COLOURS, true)) {
                    $this->formatFor($category['workspace_id'], $category['id'], $category['name'], $label, (int) $format['selling_price_cents']);
                }
            }
        }

        $pending = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT r.id, r.variants, f.variants AS format_variants, c.id AS category_id, c.name AS category, c.workspace_id, r.selling_price_cents
            FROM design_rendition r JOIN format f ON f.id = r.format_id JOIN category c ON c.id = f.category_id
            WHERE r.product_id IS NULL
            SQL);
        foreach ($pending as $rendition) {
            $labels = $this->labels($rendition['variants']);
            if ($this->holdsSeveral(['variants' => $rendition['format_variants']]) && 1 === \count($labels) && !\in_array($this->key($labels[0]), self::COLOURS, true)) {
                $format = $this->formatFor($rendition['workspace_id'], $rendition['category_id'], $rendition['category'], $labels[0], (int) $rendition['selling_price_cents']);
                $this->addSql('UPDATE design_rendition SET format_id = :format WHERE id = :id', ['format' => $format['id'], 'id' => $rendition['id']]);
            }
        }
    }

    /**
     * @param array<string, mixed> $product
     */
    private function giveFormat(array $product): void
    {
        $format = $this->formatFor($product['workspace_id'], $product['category_id'], $product['category'], $product['label'], (int) $product['selling_price_cents']);
        $rendition = $this->connection->fetchOne('SELECT id FROM design_rendition WHERE product_id = ?', [$product['id']]);

        if (false !== $rendition) {
            $this->addSql('UPDATE design_rendition SET format_id = :format WHERE product_id = :product', ['format' => $format['id'], 'product' => $product['id']]);
        } else {
            $design = (new Ulid())->toRfc4122();
            $this->addSql(
                'INSERT INTO design (id, workspace_id, name, status, current, validated_at, created_at) VALUES (:id, :workspace, :name, \'validated\', FALSE, :at, :at)',
                ['id' => $design, 'workspace' => $product['workspace_id'], 'name' => $product['name'], 'at' => $product['created_at']],
            );
            $this->addSql(
                'INSERT INTO design_rendition (id, design_id, format_id, product_id, product_name, selling_price_cents, variants, adaptations, done_adaptations, created_at) VALUES (:id, :design, :format, :product, :name, :price, \'[]\', :adaptations, :adaptations, :at)',
                ['id' => (new Ulid())->toRfc4122(), 'design' => $design, 'format' => $format['id'], 'product' => $product['id'], 'name' => $product['name'], 'price' => $product['selling_price_cents'], 'adaptations' => $format['adaptations'], 'at' => $product['created_at']],
            );
        }

        $this->addSql('UPDATE product SET variants = \'[]\', archived_variants = \'[]\', former_variant = :label WHERE id = :id', ['label' => $product['label'], 'id' => $product['id']]);
    }

    /**
     * @return array{id: string, adaptations: string}
     */
    private function formatFor(string $workspace, string $category, string $categoryName, string $label, int $price): array
    {
        return $this->formatsByLabel[$category."\n".$this->key($label)] ??= $this->existingFormat($category, $categoryName, $label)
            ?? $this->newFormat($workspace, $category, $categoryName, $label, $price);
    }

    /**
     * @return array{id: string, adaptations: string}|null
     */
    private function existingFormat(string $category, string $categoryName, string $label): ?array
    {
        $names = 'original' === $this->key($label) ? [$this->key($label), $this->key($categoryName)] : [$this->key($label)];
        foreach ($this->formats as $format) {
            if ($format['category_id'] !== $category || $this->holdsSeveral($format)) {
                continue;
            }
            $held = $this->labels($format['variants']);
            if (\in_array($this->key($format['name']), $names, true) || (1 === \count($held) && $this->key($held[0]) === $this->key($label))) {
                return ['id' => $format['id'], 'adaptations' => $format['adaptations']];
            }
        }

        return null;
    }

    /**
     * @return array{id: string, adaptations: string}
     */
    private function newFormat(string $workspace, string $category, string $categoryName, string $label, int $price): array
    {
        $template = array_find($this->formats, fn (array $format): bool => $format['category_id'] === $category && $this->holdsSeveral($format));
        $taken = array_any($this->formats, fn (array $format): bool => $format['workspace_id'] === $workspace && $this->key($format['name']) === $this->key($label));
        $format = [
            'id' => (new Ulid())->toRfc4122(),
            'workspace_id' => $workspace,
            'category_id' => $category,
            'name' => $taken ? \sprintf('%s %s', $categoryName, $label) : $label,
            'variants' => '[]',
            'adaptations' => $template['adaptations'] ?? '[]',
            'selling_price_cents' => $template['selling_price_cents'] ?? $price,
        ];
        $this->formats[] = $format;
        $this->addSql(
            'INSERT INTO format (id, workspace_id, category_id, name, variants, adaptations, selling_price_cents) VALUES (:id, :workspace_id, :category_id, :name, :variants, :adaptations, :selling_price_cents)',
            $format,
        );

        return ['id' => $format['id'], 'adaptations' => $format['adaptations']];
    }

    /**
     * @param list<string> $products
     */
    private function forgetLabels(array $products): void
    {
        if ([] === $products) {
            return;
        }
        $parameters = ['products' => $products];
        $types = ['products' => ArrayParameterType::STRING];
        foreach ([...self::LABELLED_TABLES, 'discount_condition_target'] as $table) {
            $this->addSql(\sprintf('UPDATE %s SET variant = NULL WHERE product_id IN (:products) AND variant IS NOT NULL', $table), $parameters, $types);
        }
        foreach ([['order_line', 'takings', 'item,'], ['order_supply', 'takings', 'item,'], ['stock_check_line', 'moves', '']] as [$table, $column, $path]) {
            $stored = \sprintf("e #>> '{%1\$sproductId}' IN (:products) AND e #>> '{%1\$svariant}' IS NOT NULL", $path);
            $this->addSql(\sprintf(<<<'SQL'
                UPDATE %1$s SET %2$s = (
                    SELECT jsonb_agg(CASE WHEN %3$s THEN jsonb_set(e, '{%4$svariant}', 'null') ELSE e END ORDER BY item.position)
                    FROM jsonb_array_elements(%2$s) WITH ORDINALITY AS item(e, position)
                )
                WHERE EXISTS (SELECT 1 FROM jsonb_array_elements(%2$s) AS item(e) WHERE %3$s)
                SQL, $table, $column, $stored, $path), $parameters, $types);
        }
        $covered = "c->>'productId' IN (:products) AND c->>'variant' IS NOT NULL";
        $this->addSql(\sprintf(<<<'SQL'
            UPDATE "order" SET applied_discounts = (
                SELECT jsonb_agg(
                    CASE WHEN d -> 'covers' IS NOT NULL THEN jsonb_set(d, '{covers}', (
                        SELECT jsonb_agg(CASE WHEN %1$s THEN jsonb_set(c, '{variant}', 'null') ELSE c END ORDER BY cover.position)
                        FROM jsonb_array_elements(d -> 'covers') WITH ORDINALITY AS cover(c, position)
                    )) ELSE d END
                    ORDER BY discount.position
                )
                FROM jsonb_array_elements(applied_discounts) WITH ORDINALITY AS discount(d, position)
            )
            WHERE EXISTS (
                SELECT 1
                FROM jsonb_array_elements(applied_discounts) AS discount(d),
                     jsonb_array_elements(d -> 'covers') AS cover(c)
                WHERE %1$s
            )
            SQL, $covered), ['products' => array_map(static fn (string $id): string => (string) Ulid::fromString($id), $products)], $types);
    }

    private function retargetConditions(): void
    {
        $targets = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT t.id, t.variant, c.id AS category_id, c.name AS category, c.workspace_id
            FROM discount_condition_target t JOIN category c ON c.id = t.category_id
            WHERE t.kind = 'category' AND t.variant IS NOT NULL
            SQL);
        foreach ($targets as $target) {
            if (\in_array($this->key($target['variant']), self::COLOURS, true)) {
                continue;
            }
            $format = $this->formatFor($target['workspace_id'], $target['category_id'], $target['category'], $target['variant'], 0);
            $this->addSql('UPDATE discount_condition_target SET kind = \'format\', format_id = :format, category_id = NULL, variant = NULL WHERE id = :id', ['format' => $format['id'], 'id' => $target['id']]);
        }
    }

    /**
     * @param array<string, array<string, mixed>> $products
     */
    private function emptyCategoryLists(array $products): void
    {
        $kept = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, category_id, variants FROM product') as $product) {
            if (isset($products[$product['id']])) {
                continue;
            }
            foreach ($this->labels($product['variants']) as $label) {
                $kept[$product['category_id']."\n".$this->key($label)] = true;
            }
        }
        foreach ($this->connection->fetchAllAssociative('SELECT id, variants, archived_variants FROM category') as $category) {
            $remaining = fn (string $label): bool => isset($kept[$category['id']."\n".$this->key($label)]) || !isset($this->formatsByLabel[$category['id']."\n".$this->key($label)]);
            $variants = array_values(array_filter($this->labels($category['variants']), $remaining));
            $archived = array_values(array_filter($this->labels($category['archived_variants']), $remaining));
            if ($variants !== $this->labels($category['variants'])) {
                $this->addSql('UPDATE category SET variants = :variants, archived_variants = :archived WHERE id = :id', ['variants' => $this->json($variants), 'archived' => $this->json($archived), 'id' => $category['id']]);
            }
        }
    }

    private function dropSplitFormats(): void
    {
        foreach ($this->formats as $format) {
            if ($this->holdsSeveral($format)) {
                $this->addSql('DELETE FROM format WHERE id = :id AND NOT EXISTS (SELECT 1 FROM design_rendition WHERE format_id = :id)', ['id' => $format['id']]);
            }
        }
    }

    /**
     * @param array<string, mixed> $format
     */
    private function holdsSeveral(array $format): bool
    {
        return \count($this->labels($format['variants'])) > 1;
    }

    /**
     * @return list<string>
     */
    private function labels(string $json): array
    {
        return json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<string> $labels
     */
    private function json(array $labels): string
    {
        return json_encode($labels, \JSON_THROW_ON_ERROR);
    }

    private function key(string $label): string
    {
        return mb_strtolower(trim($label));
    }
}
