<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A classed inventory line remembers how many units its class covers';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stock_check_line ADD dismissed_units INT DEFAULT 0 NOT NULL');
        $this->addSql('UPDATE stock_check_line SET dismissed_units = GREATEST(expected - counted, 0) WHERE dismissed');
        $this->addSql('ALTER TABLE stock_check_line ALTER dismissed_units DROP DEFAULT');
        $this->addSql('ALTER TABLE stock_check_line DROP dismissed');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stock_check_line ADD dismissed BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('UPDATE stock_check_line SET dismissed = dismissed_units > 0');
        $this->addSql('ALTER TABLE stock_check_line ALTER dismissed DROP DEFAULT');
        $this->addSql('ALTER TABLE stock_check_line DROP dismissed_units');
    }
}
