<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Product types become categories, gabarits formats and declinations renditions';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE product_type RENAME TO category');
        $this->addSql('ALTER TABLE gabarit RENAME TO format');
        $this->addSql('ALTER TABLE design_declination RENAME TO design_rendition');
        $this->addSql('ALTER TABLE product RENAME COLUMN type_id TO category_id');
        $this->addSql('ALTER TABLE format RENAME COLUMN type_id TO category_id');
        $this->addSql('ALTER TABLE design_rendition RENAME COLUMN gabarit_id TO format_id');
        $this->addSql('ALTER TABLE discount_condition_target RENAME COLUMN type_id TO category_id');
        $this->addSql('ALTER TABLE category RENAME CONSTRAINT product_type_pkey TO category_pkey');
        $this->addSql('ALTER TABLE format RENAME CONSTRAINT gabarit_pkey TO format_pkey');
        $this->addSql('ALTER TABLE design_rendition RENAME CONSTRAINT design_declination_pkey TO design_rendition_pkey');
        $this->addSql('ALTER INDEX product_type_workspace_name RENAME TO category_workspace_name');
        $this->addSql('ALTER INDEX product_type_workspace_code RENAME TO category_workspace_code');
        $this->addSql('ALTER INDEX gabarit_workspace_name RENAME TO format_workspace_name');
        $this->addSql('ALTER INDEX design_declination_product_idx RENAME TO design_rendition_product_idx');
        $this->addSql('ALTER INDEX idx_cbe4ef2de41dc9b2 RENAME TO IDX_8C9047EE41DC9B2');
        $this->addSql('ALTER INDEX idx_cbe4ef2d8b339010 RENAME TO IDX_8C9047ED629F605');
        $this->addSql('ALTER INDEX idx_c49f1c5482d40a1f RENAME TO IDX_DEBA72DF82D40A1F');
        $this->addSql('ALTER INDEX idx_c49f1c54c54c8c93 RENAME TO IDX_DEBA72DF12469DE2');
        $this->addSql('ALTER INDEX idx_136758882d40a1f RENAME TO IDX_64C19C182D40A1F');
        $this->addSql('ALTER INDEX idx_d34a04adc54c8c93 RENAME TO IDX_D34A04AD12469DE2');
        $this->addSql('ALTER INDEX idx_ded870c7c54c8c93 RENAME TO IDX_DED870C712469DE2');
        $this->addSql('ALTER TABLE design_rendition RENAME CONSTRAINT fk_cbe4ef2de41dc9b2 TO FK_8C9047EE41DC9B2');
        $this->addSql('ALTER TABLE design_rendition RENAME CONSTRAINT fk_cbe4ef2d8b339010 TO FK_8C9047ED629F605');
        $this->addSql('ALTER TABLE format RENAME CONSTRAINT fk_c49f1c5482d40a1f TO FK_DEBA72DF82D40A1F');
        $this->addSql('ALTER TABLE format RENAME CONSTRAINT fk_c49f1c54c54c8c93 TO FK_DEBA72DF12469DE2');
        $this->addSql('ALTER TABLE category RENAME CONSTRAINT fk_136758882d40a1f TO FK_64C19C182D40A1F');
        $this->addSql('ALTER TABLE product RENAME CONSTRAINT fk_d34a04adc54c8c93 TO FK_D34A04AD12469DE2');
        $this->addSql('ALTER TABLE discount_condition_target RENAME CONSTRAINT fk_ded870c7c54c8c93 TO FK_DED870C712469DE2');
        $this->addSql('UPDATE discount_condition_target SET kind = \'category\' WHERE kind = \'type\'');
        $this->addSql('UPDATE reference_format SET template = replace(replace(template, \'{type}\', \'{category}\'), \'{type:\', \'{category:\') WHERE kind = \'product\'');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('UPDATE discount_condition_target SET kind = \'type\' WHERE kind = \'category\'');
        $this->addSql('UPDATE reference_format SET template = replace(replace(template, \'{category}\', \'{type}\'), \'{category:\', \'{type:\') WHERE kind = \'product\'');
        $this->addSql('ALTER TABLE discount_condition_target RENAME CONSTRAINT FK_DED870C712469DE2 TO fk_ded870c7c54c8c93');
        $this->addSql('ALTER TABLE product RENAME CONSTRAINT FK_D34A04AD12469DE2 TO fk_d34a04adc54c8c93');
        $this->addSql('ALTER TABLE category RENAME CONSTRAINT FK_64C19C182D40A1F TO fk_136758882d40a1f');
        $this->addSql('ALTER TABLE format RENAME CONSTRAINT FK_DEBA72DF12469DE2 TO fk_c49f1c54c54c8c93');
        $this->addSql('ALTER TABLE format RENAME CONSTRAINT FK_DEBA72DF82D40A1F TO fk_c49f1c5482d40a1f');
        $this->addSql('ALTER TABLE design_rendition RENAME CONSTRAINT FK_8C9047ED629F605 TO fk_cbe4ef2d8b339010');
        $this->addSql('ALTER TABLE design_rendition RENAME CONSTRAINT FK_8C9047EE41DC9B2 TO fk_cbe4ef2de41dc9b2');
        $this->addSql('ALTER INDEX IDX_DED870C712469DE2 RENAME TO idx_ded870c7c54c8c93');
        $this->addSql('ALTER INDEX IDX_D34A04AD12469DE2 RENAME TO idx_d34a04adc54c8c93');
        $this->addSql('ALTER INDEX IDX_64C19C182D40A1F RENAME TO idx_136758882d40a1f');
        $this->addSql('ALTER INDEX IDX_DEBA72DF12469DE2 RENAME TO idx_c49f1c54c54c8c93');
        $this->addSql('ALTER INDEX IDX_DEBA72DF82D40A1F RENAME TO idx_c49f1c5482d40a1f');
        $this->addSql('ALTER INDEX IDX_8C9047ED629F605 RENAME TO idx_cbe4ef2d8b339010');
        $this->addSql('ALTER INDEX IDX_8C9047EE41DC9B2 RENAME TO idx_cbe4ef2de41dc9b2');
        $this->addSql('ALTER INDEX design_rendition_product_idx RENAME TO design_declination_product_idx');
        $this->addSql('ALTER INDEX format_workspace_name RENAME TO gabarit_workspace_name');
        $this->addSql('ALTER INDEX category_workspace_code RENAME TO product_type_workspace_code');
        $this->addSql('ALTER INDEX category_workspace_name RENAME TO product_type_workspace_name');
        $this->addSql('ALTER TABLE design_rendition RENAME CONSTRAINT design_rendition_pkey TO design_declination_pkey');
        $this->addSql('ALTER TABLE format RENAME CONSTRAINT format_pkey TO gabarit_pkey');
        $this->addSql('ALTER TABLE category RENAME CONSTRAINT category_pkey TO product_type_pkey');
        $this->addSql('ALTER TABLE discount_condition_target RENAME COLUMN category_id TO type_id');
        $this->addSql('ALTER TABLE design_rendition RENAME COLUMN format_id TO gabarit_id');
        $this->addSql('ALTER TABLE format RENAME COLUMN category_id TO type_id');
        $this->addSql('ALTER TABLE product RENAME COLUMN category_id TO type_id');
        $this->addSql('ALTER TABLE design_rendition RENAME TO design_declination');
        $this->addSql('ALTER TABLE format RENAME TO gabarit');
        $this->addSql('ALTER TABLE category RENAME TO product_type');
    }
}
