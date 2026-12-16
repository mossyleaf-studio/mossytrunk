<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215092319 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Index orders with applied discount rule IDs';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE INDEX order_rule_discount_workspace_idx
            ON "order" (workspace_id, id)
            WHERE jsonb_path_exists(applied_discounts::jsonb, '$[*] ? (@.ruleId.type() == "string")')
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX order_rule_discount_workspace_idx');
    }
}
