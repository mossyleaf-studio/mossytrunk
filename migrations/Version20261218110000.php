<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A service item and an order line can be marked outside the catalogue';
    }

    public function up(Schema $schema): void
    {
        foreach (['order_line', 'external_item'] as $table) {
            $this->addSql(\sprintf('ALTER TABLE %s ADD outside_catalogue BOOLEAN DEFAULT false NOT NULL', $table));
            $this->addSql(\sprintf('ALTER TABLE %s ALTER outside_catalogue DROP DEFAULT', $table));
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE order_line DROP outside_catalogue');
        $this->addSql('ALTER TABLE external_item DROP outside_catalogue');
    }
}
