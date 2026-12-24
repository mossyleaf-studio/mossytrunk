<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A design card goes with its product: remove the cards of products that no longer exist, then add the foreign key';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DELETE FROM design_rendition WHERE product_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM product WHERE product.id = design_rendition.product_id)');
        $this->addSql('ALTER TABLE design_rendition ADD CONSTRAINT FK_design_rendition_product FOREIGN KEY (product_id) REFERENCES product (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE design_rendition DROP CONSTRAINT FK_design_rendition_product');
    }
}
