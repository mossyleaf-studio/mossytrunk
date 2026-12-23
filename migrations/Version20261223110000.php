<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A design declares its variants; designs and products keep the archived ones';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE design ADD variants JSON DEFAULT \'[]\' NOT NULL');
        $this->addSql('ALTER TABLE design ADD archived_variants JSON DEFAULT \'[]\' NOT NULL');
        $this->addSql('ALTER TABLE product ADD archived_variants JSON DEFAULT \'[]\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE design DROP variants');
        $this->addSql('ALTER TABLE design DROP archived_variants');
        $this->addSql('ALTER TABLE product DROP archived_variants');
    }
}
