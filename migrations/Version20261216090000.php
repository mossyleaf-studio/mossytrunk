<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store order applied discounts as jsonb';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP INDEX order_rule_discount_workspace_idx');
        $this->addSql('ALTER TABLE "order" ALTER applied_discounts TYPE JSONB USING applied_discounts::jsonb');
        $this->addSql(<<<'SQL'
            CREATE INDEX order_rule_discount_workspace_idx
            ON "order" (workspace_id, id)
            WHERE jsonb_path_exists(applied_discounts, '$[*] ? (@.ruleId.type() == "string")')
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX order_rule_discount_workspace_idx');
        $this->addSql('ALTER TABLE "order" ALTER applied_discounts TYPE JSON USING applied_discounts::json');
        $this->addSql(<<<'SQL'
            CREATE INDEX order_rule_discount_workspace_idx
            ON "order" (workspace_id, id)
            WHERE jsonb_path_exists(applied_discounts::jsonb, '$[*] ? (@.ruleId.type() == "string")')
            SQL);
    }
}
