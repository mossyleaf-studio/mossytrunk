<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129160000 extends AbstractMigration
{
    private const array TABLES = ['release_plan', 'planning_settings'];

    public function getDescription(): string
    {
        return 'Planned steps say whether they are waited for, and the planning settings get a weekly rest day (Monday by default)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE planning_settings ADD rest_day INT DEFAULT 1');
        foreach (self::TABLES as $table) {
            $this->addSql(\sprintf(<<<'SQL'
                UPDATE %s SET steps = (
                    SELECT COALESCE(json_agg(step::jsonb || '{"waiting": false}'::jsonb ORDER BY position), '[]'::json)
                    FROM json_array_elements(steps) WITH ORDINALITY AS listed(step, position)
                )
                SQL, $table));
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::TABLES as $table) {
            $this->addSql(\sprintf(<<<'SQL'
                UPDATE %s SET steps = (
                    SELECT COALESCE(json_agg(step::jsonb - 'waiting' ORDER BY position), '[]'::json)
                    FROM json_array_elements(steps) WITH ORDINALITY AS listed(step, position)
                )
                SQL, $table));
        }
        $this->addSql('ALTER TABLE planning_settings DROP rest_day');
    }
}
