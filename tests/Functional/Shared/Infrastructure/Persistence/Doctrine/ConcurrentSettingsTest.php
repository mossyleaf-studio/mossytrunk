<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\Infrastructure\Persistence\Doctrine;

use App\Tests\Support\Concurrency\RunsChildProcesses;
use App\Tests\Support\Json;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConcurrentSettingsTest extends TestCase
{
    use RunsChildProcesses;

    private const string THEME = '/api/me/theme';
    private const string PERIODICITY = '/api/accounting/urssaf/periodicity';
    private const string RATES = '/api/accounting/contribution-rates';
    private const string MOUSSE = '{"background":"#f4f1e8","accent":"#3f6b4f"}';
    private const string TERRE_CUITE = '{"background":"#f7ede6","accent":"#a4502f"}';

    private static string $user;
    private static string $directory;

    public static function setUpBeforeClass(): void
    {
        self::createDatabase();
        self::$user = Json::string(Json::decode(self::finishSetup(self::start(['tests/Support/Concurrency/child.php', 'setup'], []))), 'user');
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

    public function testTheLaterThemeIsKept(): void
    {
        self::assertSame(204, self::answer(self::put(self::THEME, self::MOUSSE)));

        self::overlap(self::THEME, self::TERRE_CUITE, self::MOUSSE);

        self::assertSame('#f4f1e8', self::value('SELECT theme_background FROM app_user'));
    }

    public function testTheLaterPeriodicityIsKept(): void
    {
        self::overlap(self::PERIODICITY, '{"periodicity":"quarterly"}', '{"periodicity":"monthly"}');

        self::assertSame('monthly', self::value('SELECT declaration_periodicity FROM workspace'));
    }

    public function testRatesOfTwoYearsAreBothKept(): void
    {
        self::overlap(self::RATES, self::rates(2025), self::rates(2026));

        $stored = self::value('SELECT contribution_rates FROM workspace');
        self::assertIsString($stored);
        self::assertStringContainsString('2025', $stored);
        self::assertStringContainsString('2026', $stored);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function changesOfTheSignedInUser(): iterable
    {
        yield 'moved' => ["UPDATE app_user SET workspace_id = (SELECT id FROM workspace WHERE name = 'Ailleurs') WHERE id = :user"];
        yield 'removed' => ['DELETE FROM app_user WHERE id = :user'];
    }

    #[DataProvider('changesOfTheSignedInUser')]
    public function testAWriteWhoseUserChangedWhileItWaitedIsRefused(string $change): void
    {
        $database = self::connect(self::database());
        $database->executeStatement("INSERT INTO workspace (id, name, created_at) VALUES (gen_random_uuid(), 'Ailleurs', now()) ON CONFLICT DO NOTHING");
        $database->executeStatement("UPDATE workspace SET declaration_periodicity = 'monthly'");
        $workspace = $database->fetchOne('SELECT workspace_id FROM app_user WHERE id = ?', [self::$user]);
        $database->beginTransaction();
        $database->executeStatement('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$workspace]);
        $write = self::put(self::PERIODICITY, '{"periodicity":"quarterly"}');
        self::awaitWaiter($database);
        $database->executeStatement($change, ['user' => self::$user]);
        $database->commit();

        self::assertSame(401, self::answer($write));
        self::assertEquals(0, $database->fetchOne("SELECT COUNT(*) FROM workspace WHERE declaration_periodicity = 'quarterly'"));
        if (false !== $database->fetchOne('SELECT 1 FROM app_user WHERE id = ?', [self::$user])) {
            self::assertSame(204, self::answer(self::put(self::PERIODICITY, '{"periodicity":"quarterly"}')));
            self::assertSame('Ailleurs', $database->fetchOne("SELECT name FROM workspace WHERE declaration_periodicity = 'quarterly'"));
            $database->update('app_user', ['workspace_id' => $workspace], ['id' => self::$user]);
        }
        $database->close();
    }

    private static function rates(int $year): string
    {
        return \sprintf('{"years":[{"year":%d,"sales":1230,"commissions":2560}]}', $year);
    }

    private static function overlap(string $uri, string $earlier, string $later): void
    {
        $first = self::put($uri, $earlier, 'first');
        for ($deadline = microtime(true) + self::SETUP_SECONDS; !is_file(self::$directory.'/first') && microtime(true) < $deadline;) {
            usleep(10_000);
        }
        $second = self::put($uri, $later, 'second');
        $results = [Json::decode(self::finish($first)), Json::decode(self::finish($second))];

        self::assertSame([204, 204], array_map(static fn (array $result): mixed => Json::at($result, 'status'), $results));
        self::assertTrue(Json::at($results[0], 'waited'), 'the later write never waited for the workspace lock: the two did not overlap');
    }

    private static function awaitWaiter(Connection $database): void
    {
        for ($deadline = microtime(true) + self::SETUP_SECONDS; microtime(true) < $deadline; usleep(10_000)) {
            $database->executeQuery('SELECT pg_stat_clear_snapshot()');
            $waiting = $database->fetchOne("SELECT count(*) FROM pg_stat_activity WHERE datname = current_database() AND wait_event_type = 'Lock' AND wait_event = 'advisory'");
            if (is_numeric($waiting) && $waiting > 0) {
                return;
            }
        }

        self::fail('The write never waited for the workspace lock.');
    }

    /**
     * @return array{resource, resource, resource}
     */
    private static function put(string $uri, string $body, ?string $barrier = null): array
    {
        return self::start(
            ['tests/Support/Concurrency/child.php', 'put', self::$user, $uri, $body],
            null === $barrier ? [] : ['CONCURRENCY_BARRIER_NAME' => $barrier, 'CONCURRENCY_BARRIER_DIR' => self::$directory],
        );
    }

    /**
     * @param array{resource, resource, resource} $started
     */
    private static function answer(array $started): mixed
    {
        return Json::at(Json::decode(self::finish($started)), 'status');
    }

    private static function value(string $query): mixed
    {
        $database = self::connect(self::database());
        $value = $database->fetchOne($query);
        $database->close();

        return $value;
    }
}
