<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228060000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'An event has a status and application dates; existing events are confirmed';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE event ADD status VARCHAR(20) DEFAULT 'confirmed' NOT NULL, ADD approximate BOOLEAN DEFAULT false NOT NULL, ADD application_opens_on DATE DEFAULT NULL, ADD application_closing VARCHAR(20) DEFAULT 'not_announced' NOT NULL, ADD application_closes_on DATE DEFAULT NULL, ADD application_link VARCHAR(2048) DEFAULT NULL");
        $this->addSql('ALTER TABLE event ALTER status DROP DEFAULT, ALTER approximate DROP DEFAULT, ALTER application_closing DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event DROP status, DROP approximate, DROP application_opens_on, DROP application_closing, DROP application_closes_on, DROP application_link');
    }
}
