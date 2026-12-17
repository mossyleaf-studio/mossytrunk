<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity\Application;

use App\Tests\Support\Concurrency\RunsChildProcesses;
use App\Tests\Support\Json;
use PHPUnit\Framework\TestCase;

final class ConcurrentSignInsTest extends TestCase
{
    use RunsChildProcesses;

    private static string $directory;

    public static function setUpBeforeClass(): void
    {
        self::createDatabase();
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

    public function testTwoFirstSignInsWithTheSameNameOpenFernAndFernTwo(): void
    {
        $first = self::signIn('first');
        $second = self::signIn('second');
        $results = [Json::decode(self::finish($first)), Json::decode(self::finish($second))];

        $names = array_map(static fn (array $result): string => Json::string($result, 'workspace'), $results);
        sort($names);
        self::assertSame(['Fern', 'Fern (2)'], $names);
        self::assertContains(true, array_map(static fn (array $result): mixed => Json::at($result, 'waited'), $results), 'the second sign-in never waited: the two did not overlap');
    }

    /**
     * @return array{resource, resource, resource}
     */
    private static function signIn(string $account): array
    {
        return self::start(
            ['tests/Support/Concurrency/child.php', 'sign-in', $account, 'Fern'],
            ['CONCURRENCY_BARRIER_NAME' => $account, 'CONCURRENCY_BARRIER_DIR' => self::$directory],
        );
    }
}
