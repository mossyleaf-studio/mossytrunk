<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Orders keep the channel rates they were charged at; existing orders are backfilled from their channel\'s current rates (what the code applied until now), and the fee label from their stored charges';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "order" ADD channel_rates JSONB DEFAULT \'[]\' NOT NULL');
        $this->addSql('ALTER TABLE "order" ADD sale_fee_label VARCHAR(100) DEFAULT NULL');
        $this->addSql(<<<'SQL'
            UPDATE "order" o
            SET channel_rates = COALESCE((
                SELECT jsonb_agg(jsonb_build_object('label', c.label, 'kind', c.kind, 'amount', c.amount) ORDER BY c.id)
                FROM sales_channel_cost c
                WHERE c.channel_id = o.channel_id
            ), '[]'::jsonb)
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE "order" o
            SET sale_fee_label = o.channel_charges::jsonb -> -1 ->> 'label'
            WHERE jsonb_array_length(o.channel_charges::jsonb) > 0
              AND EXISTS (SELECT 1 FROM order_imported_sale s WHERE s.order_id = o.id AND s.fee > 0)
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "order" DROP sale_fee_label');
        $this->addSql('ALTER TABLE "order" DROP channel_rates');
    }
}
