<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A supplier order line remembers the price group it was billed in';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE supplier_order_line ADD price_group VARCHAR(100) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE supplier_order_line DROP price_group');
    }
}
