<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Order lines and order supplies keep each batch of units with the moment it was taken';
    }

    public function up(Schema $schema): void
    {
        foreach (['order_line', 'order_supply'] as $table) {
            $this->addSql($this->recoverAbsorbedMoment($table));
            $this->addSql(sprintf('ALTER TABLE %s ADD takings JSONB DEFAULT NULL', $table));
            $this->addSql(sprintf("UPDATE %s SET takings = jsonb_build_array(jsonb_build_object('takenWith', taken_with::text, 'quantity', quantity))", $table));
            $this->addSql(sprintf('ALTER TABLE %s ALTER takings SET NOT NULL', $table));
            $this->addSql(sprintf('ALTER TABLE %s DROP taken_with', $table));
        }
    }

    public function down(Schema $schema): void
    {
        foreach (['order_line', 'order_supply'] as $table) {
            $this->addSql(sprintf('ALTER TABLE %s ADD taken_with UUID DEFAULT NULL', $table));
            $this->addSql(sprintf("UPDATE %s SET taken_with = (takings->0->>'takenWith')::uuid", $table));
            $this->addSql(sprintf('ALTER TABLE %s ALTER taken_with SET NOT NULL', $table));
            $this->addSql(sprintf('ALTER TABLE %s DROP takings', $table));
        }
    }

    private function recoverAbsorbedMoment(string $table): string
    {
        $milliseconds = static fn (string $uuid): string => sprintf("('x' || substr(replace(%s::text, '-', ''), 1, 12))::bit(48)::bigint", $uuid);
        $apart = sprintf('abs(%s - %s) >= 1000', $milliseconds('s.id'), $milliseconds('s.order_id'));

        return sprintf(
            'UPDATE %1$s r SET taken_with = absorbed.sale_id FROM ('
            .'SELECT s.order_id, count(*) AS sales, count(*) FILTER (WHERE %2$s) AS apart, (array_agg(s.id) FILTER (WHERE %2$s))[1] AS sale_id, max(%3$s) AS latest '
            .'FROM order_imported_sale s GROUP BY s.order_id) absorbed '
            .'WHERE absorbed.order_id = r.order_id AND absorbed.sales >= 2 AND absorbed.apart = 1 AND r.taken_with = r.id '
            .'AND %4$s > GREATEST(%5$s, absorbed.latest) + 1000',
            $table,
            $apart,
            $milliseconds('s.id'),
            $milliseconds('r.id'),
            $milliseconds('r.order_id'),
        );
    }
}
