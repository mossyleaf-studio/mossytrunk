<?php

declare(strict_types=1);

namespace App\Tests\Functional\Commission\Presentation\Api;

use App\Tests\Support\Concurrency\RunsChildProcesses;
use App\Tests\Support\Json;
use PHPUnit\Framework\TestCase;

final class ConcurrentInvoicesTest extends TestCase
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

    public function testTwoInvoicesGeneratedAtTheSameMomentGetConsecutiveNumbers(): void
    {
        $opened = Json::decode(self::finishSetup(self::start(['tests/Support/Concurrency/child.php', 'invoicing-setup'], [])));
        $user = Json::string($opened, 'user');
        $running = [];
        foreach (Json::array($opened, 'commissions') as $index => $commission) {
            self::assertIsString($commission);
            $running[] = self::start(['tests/Support/Concurrency/child.php', 'invoice', $user, $commission], ['CONCURRENCY_BARRIER_NAME' => (string) $index, 'CONCURRENCY_BARRIER_DIR' => self::$directory]);
        }
        $results = array_map(static fn (array $started): array => Json::decode(self::finish($started)), $running);

        self::assertSame([204, 204], array_column($results, 'status'));
        self::assertContains(true, array_column($results, 'waited'), 'the second request never waited for the workspace lock: the two did not overlap');
        $database = self::connect(self::database());
        self::assertSame([1, 2], $database->fetchFirstColumn('SELECT number FROM commission_document ORDER BY number'));
        $database->close();
    }
}
