<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A restock always belongs to an event: drop its unused day';
    }

    public function up(Schema $schema): void
    {
        $withoutEvent = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM restock WHERE event_id IS NULL');
        $this->abortIf($withoutEvent > 0, \sprintf('%d restock(s) have no event: move them onto an event before migrating.', $withoutEvent));

        $this->addSql('ALTER TABLE restock DROP day');
        $this->addSql('ALTER TABLE restock ALTER event_id SET NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE restock ALTER event_id DROP NOT NULL');
        $this->addSql('ALTER TABLE restock ADD day DATE DEFAULT NULL');
    }
}
