<?php

declare(strict_types=1);

namespace App\Tests\Functional\Design\Infrastructure;

use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesCategories;
use App\Tests\Support\CreatesDesignedProducts;
use App\Tests\Support\RunsMigrations;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class OrphanRenditionMigrationTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesCategories;
    use CreatesDesignedProducts;
    use RunsMigrations;

    public function testOnlyTheRenditionsOfProductsThatNoLongerExistAreRemoved(): void
    {
        self::actAsMemberOf();
        $category = self::createCategory('Carte', ['15x15' => 500]);
        $kept = $this->validated('Renard', $category, []);
        $orphaned = $this->validated('Loup', $category, []);
        $connection = self::getContainer()->get(Connection::class);
        $connection->executeStatement('ALTER TABLE design_rendition DROP CONSTRAINT FK_design_rendition_product');
        $connection->executeStatement('UPDATE design_rendition SET product_id = ? WHERE design_id = ?', [(new Ulid())->toRfc4122(), Ulid::fromString($orphaned)->toRfc4122()]);
        $pending = $this->validated('Ours', $category, []);
        $connection->executeStatement('UPDATE design_rendition SET product_id = NULL WHERE design_id = ?', [Ulid::fromString($pending)->toRfc4122()]);

        self::migrate('Version20261227090000');
        $this->clear();

        self::assertSame([1, 0, 1], array_map(fn (string $design): int => \count($this->view($design)->renditions), [$kept, $orphaned, $pending]));
    }
}
