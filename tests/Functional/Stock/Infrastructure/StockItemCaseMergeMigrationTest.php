<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock\Infrastructure;

use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class StockItemCaseMergeMigrationTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private Connection $connection;
    private string $product;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        $this->connection = self::getContainer()->get(Connection::class);
        $this->product = Ulid::fromString(self::createProduct('Forêt', 400, variants: ['Vert', 'Bleu']))->toRfc4122();
    }

    public function testItemsSplitByCaseBecomeOneUnderTheSpellingSold(): void
    {
        $old = $this->insertItem('vert', 5);
        $olderLot = $this->insertLot($old, 2, '2026-01-01');
        $newerLot = $this->insertLot($old, 3, '2026-02-01');
        $count = (new Ulid())->toRfc4122();
        $this->insertItem('Vert', -1, $count);
        $this->insertItem('bleu', 2);

        $this->migrate();

        self::assertSame(
            [['variant' => 'Bleu', 'on_hand' => 2, 'last_count_id' => null], ['variant' => 'Vert', 'on_hand' => 4, 'last_count_id' => $count]],
            $this->connection->fetchAllAssociative('SELECT variant, on_hand, last_count_id FROM stock_item ORDER BY variant'),
        );
        self::assertSame(
            [['id' => $olderLot, 'remaining' => 1], ['id' => $newerLot, 'remaining' => 3]],
            $this->connection->fetchAllAssociative('SELECT l.id, l.remaining FROM stock_lot l JOIN stock_item i ON i.id = l.item_id WHERE i.id = ? ORDER BY l.received_at', [$old]),
        );
        self::assertSame(
            2,
            $this->connection->fetchOne('SELECT COUNT(*) FROM stock_lot WHERE received_with > ?', [$count]),
        );
    }

    private function migrate(): void
    {
        $file = __DIR__.'/../../../../migrations/Version20261226090000.php';
        require_once $file;
        $class = 'DoctrineMigrations\\'.basename($file, '.php');
        $migration = new $class($this->connection, new NullLogger());
        self::assertInstanceOf(AbstractMigration::class, $migration);
        $migration->up(new Schema());
        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }
    }

    private function insertItem(string $variant, int $onHand, ?string $lastCount = null): string
    {
        $id = (new Ulid())->toRfc4122();
        $this->connection->executeStatement(
            'INSERT INTO stock_item (id, variant, on_hand, last_count_id, workspace_id, product_id) SELECT ?, ?, ?, ?, workspace_id, id FROM product WHERE id = ?',
            [$id, $variant, $onHand, $lastCount, $this->product],
        );

        return $id;
    }

    private function insertLot(string $item, int $quantity, string $receivedAt): string
    {
        $id = (new Ulid())->toRfc4122();
        $this->connection->executeStatement(
            "INSERT INTO stock_lot (id, received_with, quantity, remaining, received_at, origin, total_cost_cents, item_id) VALUES (?, ?, ?, ?, ?, 'purchase', 100, ?)",
            [$id, $id, $quantity, $quantity, $receivedAt, $item],
        );

        return $id;
    }
}
