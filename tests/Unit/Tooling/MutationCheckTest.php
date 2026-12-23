<?php

declare(strict_types=1);

namespace App\Tests\Unit\Tooling;

use App\Tests\Support\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final class MutationCheckTest extends TestCase
{
    private const string STOCK = 'src/Stock/Domain';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/mutation-check-'.bin2hex(random_bytes(6));
        $this->write('infection.json5.dist', ['timeout' => 1]);
        $this->write('infection.changed.json5', ['timeout' => 1]);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testATimeoutFailsUnlessItsReasonIsGiven(): void
    {
        $this->report(['timeouted' => 1]);
        $this->limits(100);

        [$code, $output] = $this->check();

        self::assertSame(1, $code);
        self::assertStringContainsString('src/Stock/Domain/StockItem.php:12: Plus timed out', $output);

        $this->limits(100, ['src/Stock/Domain/StockItem.php' => ['Plus' => 'infinite loop']]);

        self::assertSame(0, $this->check()[0]);
    }

    public function testATimedOutMutantThatFailsItsTestsOnASecondRunIsCaught(): void
    {
        $this->report(['timeouted' => 1]);
        $this->limits(100);
        $this->secondRun('exit(1);');

        self::assertSame(0, $this->check()[0]);
    }

    /** @return iterable<string, array{string, string}> */
    public static function secondRunsThatCatchNothing(): iterable
    {
        yield 'the tests pass' => ['exit(0);', 'its tests passed when run again'];
        yield 'the tests still run after the whole timeout' => ['sleep(5);', 'timed out twice'];
    }

    #[DataProvider('secondRunsThatCatchNothing')]
    public function testATimedOutMutantThatNoTestFailsOnASecondRunLowersTheScore(string $phpunit, string $expected): void
    {
        $this->report(['timeouted' => 1, 'killed' => 1]);
        $this->limits(100);
        $this->secondRun($phpunit);

        [$code, $output] = $this->check();

        self::assertSame(1, $code);
        self::assertStringContainsString($expected, $output);
        self::assertStringContainsString('src/Stock/Domain: MSI 50.00% below its ratchet 100', $output);
    }

    /** @return iterable<string, array{array<string, int>, int}> */
    public static function changes(): iterable
    {
        yield 'no mutant' => [[], 0];
        yield 'one mutant, not caught' => [['escaped' => 1], 0];
        yield 'two of a few mutants, not caught' => [['escaped' => 2, 'killed' => 6], 1];
        yield 'a fifth not caught' => [['escaped' => 10, 'killed' => 40], 0];
        yield 'more than a fifth not caught' => [['escaped' => 11, 'killed' => 40], 1];
        yield 'a line no test runs' => [['uncovered' => 1, 'killed' => 500], 1];
    }

    /** @param array<string, int> $counts */
    #[DataProvider('changes')]
    public function testChangedLinesAreJudgedTogether(array $counts, int $expected): void
    {
        $this->report($counts);
        $this->limits(100);

        self::assertSame($expected, $this->check('changed')[0]);
    }

    public function testEachMutantNotCaughtIsNamedWithItsDiff(): void
    {
        $this->report(['escaped' => 1, 'uncovered' => 1]);
        $this->limits(100);

        $output = $this->check('changed')[1];

        self::assertStringContainsString("src/Stock/Domain/StockItem.php:12: Plus (its tests still pass)\n- \$a + \$b", $output);
        self::assertStringContainsString("src/Stock/Domain/StockItem.php:12: Plus (no test runs this line)\n- \$a + \$b", $output);
    }

    public function testAMissingReportFails(): void
    {
        $this->limits(100);

        self::assertSame(2, $this->check('changed')[0]);
    }

    public function testAMergeInAnyFolderInfectionMutatesStartsTheCheck(): void
    {
        $root = \dirname(__DIR__, 3);
        $workflow = (string) file_get_contents($root.'/.github/workflows/mutation.yml');
        $source = Json::array(Json::decode((string) file_get_contents($root.'/infection.json5.dist')), 'source');

        foreach (Json::array($source, 'directories') as $folder) {
            self::assertIsString($folder);
            self::assertStringContainsString("- $folder/**\n", $workflow);
        }
    }

    /** @param array<string, int> $counts */
    private function report(array $counts): void
    {
        $mutant = [
            'id' => 'abc',
            'diff' => '- $a + $b',
            'mutator' => ['mutatorName' => 'Plus', 'originalFilePath' => '/app/src/Stock/Domain/StockItem.php', 'originalStartLine' => 12],
        ];
        $total = array_sum($counts);
        $missed = ($counts['escaped'] ?? 0) + ($counts['uncovered'] ?? 0);

        $this->write('report.json', [
            'stats' => ['msi' => 0 === $total ? 0 : ($total - $missed) / $total * 100],
            ...array_map(static fn (int $count): array => array_fill(0, $count, $mutant), $counts),
        ]);
    }

    /** @param array<string, array<string, string>> $timeouts */
    private function limits(int $folder, array $timeouts = []): void
    {
        $this->write('rules.json', ['mutationMsi' => [self::STOCK => $folder], 'mutationChangedMsi' => 80, 'mutationTimeouts' => $timeouts]);
    }

    private function secondRun(string $phpunit): void
    {
        (new Filesystem())->dumpFile($this->directory.'/infection/phpunitConfiguration.abc.infection.xml', '');
        (new Filesystem())->dumpFile($this->directory.'/vendor/bin/phpunit', '<?php '.$phpunit);
    }

    /** @param array<string, mixed> $content */
    private function write(string $file, array $content): void
    {
        (new Filesystem())->dumpFile($this->directory.'/'.$file, json_encode($content, \JSON_THROW_ON_ERROR));
    }

    /** @return array{int, string} */
    private function check(string ...$arguments): array
    {
        $process = new Process([\PHP_BINARY, \dirname(__DIR__, 3).'/bin/mutation', 'report.json', ...array_values($arguments)], $this->directory, ['TMPDIR' => $this->directory]);
        $process->run();

        return [(int) $process->getExitCode(), $process->getOutput().$process->getErrorOutput()];
    }
}
