<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Infrastructure\Persistence\Doctrine;

use App\Tests\Support\Concurrency\RunsChildProcesses;
use App\Tests\Support\Json;
use PHPUnit\Framework\TestCase;

final class ConcurrentTokenRefreshTest extends TestCase
{
    use RunsChildProcesses;

    private static string $user;
    private static string $directory;

    public static function setUpBeforeClass(): void
    {
        self::createDatabase();
        self::$user = Json::string(Json::decode(self::finishSetup(self::start(['tests/Support/Concurrency/child.php', 'setup'], []))), 'user');
        self::finishSetup(self::start(['tests/Support/Concurrency/child.php', 'connect-etsy', self::$user], []));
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

    public function testTwoOperationsStartedWithAnExpiredTokenRefreshItOnce(): void
    {
        $first = self::authorize('first');
        $second = self::authorize('second');
        $results = [Json::decode(self::finish($first)), Json::decode(self::finish($second))];

        self::assertSame(1, array_sum(array_map(static fn (array $result): int => Json::int($result, 'remoteRefreshes'), $results)));
        self::assertSame(['fake-access-renewed', 'fake-access-renewed'], array_map(static fn (array $result): string => Json::string($result, 'accessToken'), $results));
    }

    /**
     * @return array{resource, resource, resource}
     */
    private static function authorize(string $name): array
    {
        return self::start(
            ['tests/Support/Concurrency/child.php', 'authorize-etsy', self::$user],
            ['CONCURRENCY_BARRIER_NAME' => $name, 'CONCURRENCY_BARRIER_DIR' => self::$directory],
        );
    }
}
