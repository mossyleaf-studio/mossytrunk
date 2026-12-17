<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A discount rule stores its trigger (automatic or manual) instead of a manual flag';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE discount_rule ADD trigger VARCHAR(16) DEFAULT 'automatic' NOT NULL");
        $this->addSql("UPDATE discount_rule SET trigger = 'manual' WHERE manual");
        $this->addSql('ALTER TABLE discount_rule DROP manual');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE discount_rule ADD manual BOOLEAN DEFAULT false NOT NULL');
        $this->addSql("UPDATE discount_rule SET manual = true WHERE trigger = 'manual'");
        $this->addSql('ALTER TABLE discount_rule DROP trigger');
    }
}
