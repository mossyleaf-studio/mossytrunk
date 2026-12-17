<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A user remembers whether its email was verified, and loses the email when a verified owner takes it';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD email_verified BOOLEAN DEFAULT TRUE NOT NULL');
        $this->addSql('ALTER TABLE app_user ALTER email_verified DROP DEFAULT');
        $this->addSql('ALTER TABLE app_user ALTER email DROP NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE app_user SET email = id || '@released.invalid' WHERE email IS NULL");
        $this->addSql('ALTER TABLE app_user ALTER email SET NOT NULL');
        $this->addSql('ALTER TABLE app_user DROP email_verified');
    }
}
