<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Infrastructure\Persistence\Doctrine;

use App\Tests\Support\Concurrency\RunsChildProcesses;
use App\Tests\Support\Json;
use PHPUnit\Framework\TestCase;

final class ConcurrentOrdersTest extends TestCase
{
    use RunsChildProcesses;

    private static string $user;
    private static string $product;
    private static string $directory;

    public static function setUpBeforeClass(): void
    {
        self::createDatabase();
        $opened = Json::decode(self::finishSetup(self::start(['tests/Support/Concurrency/child.php', 'setup'], [])));
        self::$user = Json::string($opened, 'user');
        self::$product = Json::string($opened, 'product');
    }

    public static function tearDownAfterClass(): void
    {
        self::dropDatabase();
    }

    protected function setUp(): void
    {
        self::$directory = sys_get_temp_dir().'/mossytrunk-barrier-'.bin2hex(random_bytes(4));
        mkdir(self::$directory);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob(self::$directory.'/*') ?: []);
        rmdir(self::$directory);
    }

    public function testTwoOrdersPlacedAtTheSameMomentLoseNoUnit(): void
    {
        $first = self::placeOrder('first', 2);
        $second = self::placeOrder('second', 3);
        $results = [Json::decode(self::finish($first)), Json::decode(self::finish($second))];

        self::assertSame([201, 201], array_map(static fn (array $result): mixed => Json::at($result, 'status'), $results));
        self::assertContains(true, array_map(static fn (array $result): mixed => Json::at($result, 'waited'), $results), 'the second request never waited for the workspace lock: the two did not overlap');
        $database = self::connect(self::database());
        self::assertEquals(5, $database->fetchOne('SELECT SUM(remaining) FROM stock_lot'));
        self::assertEquals(2, $database->fetchOne('SELECT COUNT(*) FROM "order"'));
        $database->close();
    }

    /**
     * @return array{resource, resource, resource}
     */
    private static function placeOrder(string $name, int $quantity): array
    {
        return self::start(
            ['tests/Support/Concurrency/child.php', 'order', self::$user, self::$product, (string) $quantity],
            ['CONCURRENCY_BARRIER_NAME' => $name, 'CONCURRENCY_BARRIER_DIR' => self::$directory],
        );
    }
}
