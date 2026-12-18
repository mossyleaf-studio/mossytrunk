<?php

declare(strict_types=1);

namespace App\Tests\Support\Concurrency;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;

trait RunsChildProcesses
{
    private const string TOKEN = 'concurrency';
    private const int CHILD_SECONDS = 120;
    private const int SETUP_SECONDS = 60;

    private static function token(): string
    {
        return self::TOKEN.getenv('TEST_TOKEN');
    }

    private static function database(): string
    {
        return 'app_test'.self::token();
    }

    private static function createDatabase(): void
    {
        self::dropDatabase();
        $maintenance = self::connect('postgres');
        $maintenance->executeStatement(\sprintf('CREATE DATABASE %s', self::database()));
        $maintenance->close();
        self::finishSetup(self::start(['bin/console', 'doctrine:migrations:migrate', '--no-interaction', '--env=test'], []));
        self::finishSetup(self::start(['tests/Support/Concurrency/child.php', 'boot'], []));
    }

    private static function dropDatabase(): void
    {
        $maintenance = self::connect('postgres');
        $maintenance->executeStatement(\sprintf('DROP DATABASE IF EXISTS %s WITH (FORCE)', self::database()));
        $maintenance->close();
    }

    private static function sessions(): string
    {
        $maintenance = self::connect('postgres');
        $rows = $maintenance->fetchAllAssociative('SELECT pid, state, wait_event_type, wait_event, left(query, 120) AS query FROM pg_stat_activity WHERE datname = ?', [self::database()]);
        $maintenance->close();

        return json_encode($rows, \JSON_THROW_ON_ERROR);
    }

    private static function connect(string $database): Connection
    {
        $url = $_SERVER['DATABASE_URL'] ?? '';
        self::assertIsString($url);

        return DriverManager::getConnection([...(new DsnParser(['postgresql' => 'pdo_pgsql']))->parse($url), 'dbname' => $database]);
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
            \dirname(__DIR__, 3),
            [...getenv(), 'APP_ENV' => 'test', 'APP_DEBUG' => '1', 'TEST_TOKEN' => self::token(), ...$environment],
        );
        self::assertIsResource($process);

        return [$process, $pipes[1], $pipes[2]];
    }

    /**
     * @param array{resource, resource, resource} $started
     */
    private static function finishSetup(array $started): string
    {
        return self::finish($started, self::SETUP_SECONDS);
    }

    /**
     * @param array{resource, resource, resource} $started
     */
    private static function finish(array $started, int $seconds = self::CHILD_SECONDS): string
    {
        [$process, $output, $errors] = $started;
        $collected = [(int) $output => '', (int) $errors => ''];
        $open = [$output, $errors];
        $deadline = microtime(true) + $seconds;
        while ([] !== $open && microtime(true) < $deadline) {
            $readable = $open;
            $none = null;
            stream_select($readable, $none, $none, 1);
            foreach ($readable as $stream) {
                $chunk = (string) fread($stream, 8192);
                $collected[(int) $stream] .= $chunk;
                if (feof($stream)) {
                    $open = array_values(array_filter($open, static fn ($candidate): bool => $candidate !== $stream));
                }
            }
        }
        $text = $collected[(int) $output];
        $failure = $text.$collected[(int) $errors];
        if ([] !== $open) {
            proc_terminate($process, 9);
            self::fail(\sprintf("A child process was still running after %d seconds.\nSessions of %s: %s\n%s", $seconds, self::database(), self::sessions(), $failure));
        }
        self::assertSame(0, proc_close($process), $failure);

        return $text;
    }
}
