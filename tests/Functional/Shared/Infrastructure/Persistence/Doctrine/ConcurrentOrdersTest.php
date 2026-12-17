<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Infrastructure\Persistence\Doctrine;

use App\Tests\Support\Json;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use PHPUnit\Framework\TestCase;

final class ConcurrentOrdersTest extends TestCase
{
    private const string TOKEN = 'concurrency';

    private static string $user;
    private static string $product;
    private static string $database;
    private static string $directory;

    public static function setUpBeforeClass(): void
    {
        self::$database = 'app_test'.self::TOKEN;
        $maintenance = self::connect('postgres');
        $maintenance->executeStatement(\sprintf('DROP DATABASE IF EXISTS %s WITH (FORCE)', self::$database));
        $maintenance->executeStatement(\sprintf('CREATE DATABASE %s', self::$database));
        $maintenance->close();
        self::finish(self::start(['bin/console', 'doctrine:migrations:migrate', '--no-interaction', '--env=test'], []));
        $opened = Json::decode(self::finish(self::start(['tests/Support/Concurrency/child.php', 'setup'], [])));
        self::$user = Json::string($opened, 'user');
        self::$product = Json::string($opened, 'product');
    }

    public static function tearDownAfterClass(): void
    {
        $maintenance = self::connect('postgres');
        $maintenance->executeStatement(\sprintf('DROP DATABASE IF EXISTS %s WITH (FORCE)', self::$database));
        $maintenance->close();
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
        $database = self::connect(self::$database);
        self::assertEquals(5, $database->fetchOne('SELECT SUM(remaining) FROM stock_lot'));
        self::assertEquals(2, $database->fetchOne('SELECT COUNT(*) FROM "order"'));
        $database->close();
    }

    private static function connect(string $database): Connection
    {
        $url = $_SERVER['DATABASE_URL'] ?? '';
        self::assertIsString($url);

        return DriverManager::getConnection([...(new DsnParser(['postgresql' => 'pdo_pgsql']))->parse($url), 'dbname' => $database]);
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

    /**
     * @param list<string>          $command
     * @param array<string, string> $environment
     *
     * @return array{resource, resource, resource}
     */
    private static function start(array $command, array $environment): array
    {
        $process = proc_open(
            [PHP_BINARY, ...$command],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            \dirname(__DIR__, 6),
            [...getenv(), 'APP_ENV' => 'test', 'APP_DEBUG' => '1', 'TEST_TOKEN' => self::TOKEN, ...$environment],
        );
        self::assertIsResource($process);

        return [$process, $pipes[1], $pipes[2]];
    }

    /**
     * @param array{resource, resource, resource} $started
     */
    private static function finish(array $started): string
    {
        [$process, $output, $errors] = $started;
        $text = (string) stream_get_contents($output);
        $failure = $text.stream_get_contents($errors);
        self::assertSame(0, proc_close($process), $failure);

        return $text;
    }
}
