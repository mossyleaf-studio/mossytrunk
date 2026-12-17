<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A stock item remembers its last inventory, so deleting an order leaves what was counted';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stock_item ADD last_count_id UUID DEFAULT NULL');
        $this->addSql('UPDATE stock_item i SET last_count_id = (SELECT l.check_id FROM stock_check_line l WHERE l.product_id = i.product_id AND l.variant IS NOT DISTINCT FROM i.variant ORDER BY l.check_id DESC LIMIT 1)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stock_item DROP last_count_id');
    }
}
