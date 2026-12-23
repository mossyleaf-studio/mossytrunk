<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A user may switch on the new product page';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD new_product_page BOOLEAN DEFAULT false NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP new_product_page');
    }
}
