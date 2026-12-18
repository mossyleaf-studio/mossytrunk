<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217234000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The low stock threshold of a product moves from the product to a stock setting';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE product_stock_setting (id UUID NOT NULL, product_id UUID NOT NULL, low_stock_threshold INT NOT NULL, workspace_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX product_stock_setting_product ON product_stock_setting (product_id)');
        $this->addSql('CREATE INDEX IDX_5C3FB4C982D40A1F ON product_stock_setting (workspace_id)');
        $this->addSql('ALTER TABLE product_stock_setting ADD CONSTRAINT FK_5C3FB4C982D40A1F FOREIGN KEY (workspace_id) REFERENCES workspace (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE product_stock_setting ADD CONSTRAINT FK_5C3FB4C94584665A FOREIGN KEY (product_id) REFERENCES product (id) ON DELETE CASCADE');
        $this->addSql('INSERT INTO product_stock_setting (id, product_id, low_stock_threshold, workspace_id) SELECT gen_random_uuid(), id, low_stock_threshold, workspace_id FROM product');
        $this->addSql('ALTER TABLE product DROP low_stock_threshold');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE product ADD low_stock_threshold INT DEFAULT 10 NOT NULL');
        $this->addSql('UPDATE product SET low_stock_threshold = s.low_stock_threshold FROM product_stock_setting s WHERE s.product_id = product.id');
        $this->addSql('ALTER TABLE product_stock_setting DROP CONSTRAINT FK_5C3FB4C982D40A1F');
        $this->addSql('ALTER TABLE product_stock_setting DROP CONSTRAINT FK_5C3FB4C94584665A');
        $this->addSql('DROP TABLE product_stock_setting');
    }
}
