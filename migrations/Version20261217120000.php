<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'An order stores its status (open, refunded, cancelled) in one column instead of a cancelled flag next to refunded_at';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "order" ADD status VARCHAR(16) DEFAULT \'open\' NOT NULL');
        $this->addSql('UPDATE "order" SET refunded_at = placed_at WHERE cancelled AND refunded_at IS NULL');
        $this->addSql('UPDATE "order" SET status = \'cancelled\' WHERE cancelled');
        $this->addSql('UPDATE "order" SET status = \'refunded\' WHERE NOT cancelled AND refunded_at IS NOT NULL');
        $this->addSql('ALTER TABLE "order" DROP cancelled');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "order" ADD cancelled BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('UPDATE "order" SET cancelled = true WHERE status = \'cancelled\'');
        $this->addSql('ALTER TABLE "order" DROP status');
    }
}
