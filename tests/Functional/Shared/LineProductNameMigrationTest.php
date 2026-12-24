<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared;

use App\Event\Application\ScheduleEvent\ScheduleEvent;
use App\Event\Application\ScheduleEvent\ScheduleEventHandler;
use App\Stock\Application\TakeStockCheck\CountedItem;
use App\Stock\Application\TakeStockCheck\TakeStockCheck;
use App\Stock\Application\TakeStockCheck\TakeStockCheckHandler;
use App\Tests\Support\ActsAsUser;
use App\Tests\Support\CreatesProducts;
use App\Tests\Support\RunsMigrations;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Ulid;

final class LineProductNameMigrationTest extends KernelTestCase
{
    use ActsAsUser;
    use CreatesProducts;
    use RunsMigrations;

    /**
     * @return iterable<string, array{string, ?string, string, string}>
     */
    public static function labels(): iterable
    {
        yield 'variant renamed' => ['Forêt — vert', 'Bleu', 'Forêt', 'Forêt'];
        yield 'first variant given after' => ['Forêt', 'Bleu', 'Forêt', 'Forêt'];
        yield 'current name holding the separator' => ['Forêt — nuit — vert', 'Bleu', 'Forêt — nuit', 'Forêt — nuit'];
        yield 'product renamed since' => ['Bois — vert', 'Bleu', 'Forêt', 'Bois'];
        yield 'product renamed since, no variant' => ['Bois', null, 'Forêt', 'Bois'];
        yield 'variant kept, product renamed to the start of the saved name' => ['Forêt — nuit — vert', 'vert', 'Forêt', 'Forêt — nuit'];
        yield 'variant holding the separator, product renamed since' => ['Forêt — A — B', 'A — B', 'Bois', 'Forêt'];
    }

    #[DataProvider('labels')]
    public function testTheSavedProductNameIsReadBackFromTheLabel(string $label, ?string $variant, string $current, string $expected): void
    {
        self::actAsMemberOf();
        $product = Ulid::fromString(self::createProduct($current, 400))->toRfc4122();
        $event = (string) self::getContainer()->get(ScheduleEventHandler::class)(new ScheduleEvent('Salon', 'Lyon', new \DateTimeImmutable('2030-03-14'), new \DateTimeImmutable('2030-03-15')));
        self::getContainer()->get(TakeStockCheckHandler::class)(new TakeStockCheck($event, [new CountedItem((string) Ulid::fromString($product), null, 1)]));
        $connection = self::getContainer()->get(Connection::class);
        foreach (['stock_check_line', 'order_supply', 'supplier_order_line'] as $table) {
            $connection->executeStatement(\sprintf('ALTER TABLE %s RENAME COLUMN product_name TO label', $table));
        }
        $connection->executeStatement('UPDATE stock_check_line SET label = ?, variant = ?', [$label, $variant]);

        self::migrate('Version20261227090001');

        self::assertSame($expected, $connection->fetchOne('SELECT product_name FROM stock_check_line'));
    }
}
