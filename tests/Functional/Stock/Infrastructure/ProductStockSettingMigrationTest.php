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

final class ProductStockSettingMigrationTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;

    private Connection $connection;

    protected function setUp(): void
    {
        self::actAsMemberOf();
        $this->connection = self::getContainer()->get(Connection::class);
    }

    public function testEveryProductKeepsItsThresholdThroughTheMigrationBackAndForth(): void
    {
        $custom = Ulid::fromString(self::createProduct('Sticker', 400, lowStockThreshold: 3))->toRfc4122();
        $zero = Ulid::fromString(self::createProduct('Badge', 400, lowStockThreshold: 0))->toRfc4122();
        $default = Ulid::fromString(self::createProduct('Print', 400))->toRfc4122();
        $this->connection->executeStatement('DELETE FROM product_stock_setting WHERE product_id = ?', [$default]);

        $this->migrate('down');
        self::assertSame(['3', '0', '10'], array_map($this->legacyThreshold(...), [$custom, $zero, $default]));

        $this->connection->executeStatement('UPDATE product SET low_stock_threshold = 7 WHERE id = ?', [$default]);
        $this->migrate('up');

        self::assertSame(['3', '0', '7'], array_map($this->settingThreshold(...), [$custom, $zero, $default]));
        self::assertSame($this->scalar('SELECT COUNT(*) FROM product'), $this->scalar('SELECT COUNT(*) FROM product_stock_setting'));
    }

    private function migrate(string $direction): void
    {
        $file = __DIR__.'/../../../../migrations/Version20261217234000.php';
        require_once $file;
        $class = 'DoctrineMigrations\\'.basename($file, '.php');
        $migration = new $class($this->connection, new NullLogger());
        self::assertInstanceOf(AbstractMigration::class, $migration);
        'up' === $direction ? $migration->up(new Schema()) : $migration->down(new Schema());
        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement());
        }
    }

    private function legacyThreshold(string $product): string
    {
        return $this->scalar('SELECT low_stock_threshold FROM product WHERE id = ?', [$product]);
    }

    private function settingThreshold(string $product): string
    {
        return $this->scalar('SELECT low_stock_threshold FROM product_stock_setting WHERE product_id = ?', [$product]);
    }

    /**
     * @param list<string> $parameters
     */
    private function scalar(string $sql, array $parameters = []): string
    {
        $value = $this->connection->fetchOne($sql, $parameters);

        return \is_scalar($value) ? (string) $value : '';
    }
}
