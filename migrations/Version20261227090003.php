<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227090003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'There is one product page, so no user chooses it';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP new_product_page');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD new_product_page BOOLEAN DEFAULT false NOT NULL');
    }
}
