<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Infrastructure\Persistence;

use App\Integration\Domain\ExternalItem;
use App\Tests\Support\ActsAsUser;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class ExternalItemKeyMigrationTest extends KernelTestCase
{
    use ActsAsUser;

    private const array ITEMS = [
        ['ref-7', 'Noir '],
        ['forêt', 'ÉTÉ'],
        ['İstanbul', 'Σίσυφος'],
        ['sku-1', null],
    ];

    public function testTheMigrationRewritesTheKeysLikeTheEntityAndKeepsTheCutOnesAndRestoresThemOnTheWayDown(): void
    {
        $user = self::actAsMemberOf();
        $connection = self::getContainer()->get(Connection::class);
        $workspace = $user->workspace()->id()->toRfc4122();
        $cut = str_repeat('é', 255);
        $ids = [];
        foreach ([...self::ITEMS, [$cut, null]] as [$ref, $variation]) {
            $ids[$ref] = (new Ulid())->toRfc4122();
            $connection->executeStatement(
                "INSERT INTO external_item (id, service, item_key, external_ref, label, variation, seen_at, workspace_id, outside_catalogue) VALUES (?, 'etsy', ?, ?, 'L', ?, now(), ?, false)",
                [$ids[$ref], 'old-'.$ref, $ref, $variation, $workspace],
            );
        }
        $oldKeys = $this->keys($connection);

        $this->migrate($connection, true);

        $keys = $this->keys($connection);
        foreach (self::ITEMS as [$ref, $variation]) {
            self::assertSame(ExternalItem::keyOf($ref, $variation), $keys[$ids[$ref]]);
        }
        self::assertSame($oldKeys[$ids[$cut]], $keys[$ids[$cut]]);

        $this->migrate($connection, false);

        self::assertSame('ref-7|noir', $this->keys($connection)[$ids['ref-7']]);
        self::assertSame($oldKeys[$ids[$cut]], $this->keys($connection)[$ids[$cut]]);
    }

    /**
     * @return array<string, string>
     */
    private function keys(Connection $connection): array
    {
        $keys = [];
        foreach ($connection->fetchAllAssociative('SELECT id, item_key FROM external_item') as $row) {
            self::assertIsString($row['id']);
            self::assertIsString($row['item_key']);
            $keys[$row['id']] = $row['item_key'];
        }

        return $keys;
    }

    private function migrate(Connection $connection, bool $up): void
    {
        $file = \dirname(__DIR__, 5).'/migrations/Version20261218100000.php';
        require_once $file;
        $class = 'DoctrineMigrations\\'.basename($file, '.php');
        $migration = new $class($connection, new NullLogger());
        self::assertInstanceOf(AbstractMigration::class, $migration);
        $up ? $migration->up(new Schema()) : $migration->down(new Schema());
        foreach ($migration->getSql() as $query) {
            $connection->executeStatement($query->getStatement(), array_values($query->getParameters()));
        }
    }
}
