<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129100000 extends AbstractMigration
{
    private const array TABLES = ['release_plan', 'planning_settings'];

    public function getDescription(): string
    {
        return 'Planned steps say whether they last their days for each design';
    }

    public function up(Schema $schema): void
    {
        foreach (self::TABLES as $table) {
            $this->addSql(\sprintf(<<<'SQL'
                UPDATE %s SET steps = (
                    SELECT COALESCE(json_agg(step::jsonb || '{"perDesign": false}'::jsonb ORDER BY position), '[]'::json)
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
                    SELECT COALESCE(json_agg((step::jsonb - 'perDesign') || jsonb_build_object('days', CEIL((step->>'days')::numeric)::int) ORDER BY position), '[]'::json)
                    FROM json_array_elements(steps) WITH ORDINALITY AS listed(step, position)
                )
                SQL, $table));
        }
    }
}
