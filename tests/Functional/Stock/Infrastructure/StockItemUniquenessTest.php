<?php

declare(strict_types=1);

namespace App\Tests\Functional\Stock\Infrastructure;

use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class StockItemUniquenessTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private Connection $connection;
    private string $product;
    private string $workspace;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        $this->connection = self::getContainer()->get(Connection::class);
        $this->product = Ulid::fromString(self::createProduct('Sticker', 400))->toRfc4122();
        $this->workspace = $this->scalar('SELECT workspace_id FROM product WHERE id = ?', [$this->product]);
    }

    public function testASecondItemForTheSameProductAndVariantIsRefused(): void
    {
        $this->insertItem(null, 1);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->insertItem(null, 2);
    }

    public function testTwoVariantsOfTheSameProductAreAllowed(): void
    {
        $this->insertItem('S', 1);
        $this->insertItem('M', 1);

        self::assertSame('2', $this->scalar('SELECT COUNT(*) FROM stock_item WHERE product_id = ?', [$this->product]));
    }

    public function testMergingDuplicatesSumsTheUnitsAndMovesTheLots(): void
    {
        $this->migrate('down');
        $oldest = $this->insertItem(null, 3, 150);
        $middle = $this->insertItem(null, -1, null);
        $newest = $this->insertItem(null, 4, 200);
        $small = $this->insertItem('S', 5, 90);
        $this->insertLot($oldest);
        $this->insertLot($middle);
        $this->insertLot($newest);
        $this->insertLot($small);

        $this->migrate('up');

        self::assertSame('2', $this->scalar('SELECT COUNT(*) FROM stock_item WHERE product_id = ?', [$this->product]));
        self::assertSame('6', $this->scalar('SELECT on_hand FROM stock_item WHERE id = ?', [$oldest]));
        self::assertSame('200', $this->scalar('SELECT last_unit_cost_cents FROM stock_item WHERE id = ?', [$oldest]));
        self::assertSame('5', $this->scalar('SELECT on_hand FROM stock_item WHERE id = ?', [$small]));
        self::assertSame('3', $this->scalar('SELECT COUNT(*) FROM stock_lot WHERE item_id = ?', [$oldest]));
        self::assertSame('1', $this->scalar('SELECT COUNT(*) FROM stock_lot WHERE item_id = ?', [$small]));
        self::assertSame('4', $this->scalar('SELECT COUNT(*) FROM stock_lot WHERE item_id IN (?, ?)', [$oldest, $small]));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->insertItem(null, 1);
    }

    private function migrate(string $direction): void
    {
        $file = __DIR__.'/../../../../migrations/Version20261217090000.php';
        require_once $file;
        $class = 'DoctrineMigrations\\'.basename($file, '.php');
        $migration = new $class($this->connection, new NullLogger());
        self::assertInstanceOf(AbstractMigration::class, $migration);
        'up' === $direction ? $migration->up(new Schema()) : $migration->down(new Schema());
        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement());
        }
    }

    /**
     * @param list<string> $parameters
     */
    private function scalar(string $sql, array $parameters): string
    {
        $value = $this->connection->fetchOne($sql, $parameters);

        return \is_scalar($value) ? (string) $value : '';
    }

    private function insertItem(?string $variant, int $onHand, ?int $lastUnitCost = null): string
    {
        $id = (new Ulid())->toRfc4122();
        $this->connection->executeStatement(
            'INSERT INTO stock_item (id, variant, on_hand, last_unit_cost_cents, workspace_id, product_id) VALUES (?, ?, ?, ?, ?, ?)',
            [$id, $variant, $onHand, $lastUnitCost, $this->workspace, $this->product],
        );

        return $id;
    }

    private function insertLot(string $item): void
    {
        $id = (new Ulid())->toRfc4122();
        $this->connection->executeStatement(
            "INSERT INTO stock_lot (id, received_with, quantity, remaining, received_at, origin, total_cost_cents, item_id) VALUES (?, ?, 1, 1, NOW(), 'purchase', 100, ?)",
            [$id, $id, $item],
        );
    }
}
