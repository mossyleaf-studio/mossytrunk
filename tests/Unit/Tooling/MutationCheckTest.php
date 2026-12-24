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

    public function testOnceAMutantHungTwiceTheOthersOfItsFileFailWithoutASecondRun(): void
    {
        $this->report(['timeouted' => 3]);
        $this->limits(100);
        $this->secondRun('file_put_contents("runs", ".", FILE_APPEND); sleep(5);');

        [$code, $output] = $this->check('changed');

        self::assertSame(1, $code);
        self::assertStringContainsString('0 caught, 0 escaped, 0 accepted with a reason, 0 on lines no test runs, 3 timed out', $output);
        self::assertSame('.', file_get_contents($this->directory.'/runs'));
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
        yield 'all caught' => [['killed' => 40, 'killedByStaticAnalysis' => 2], 0];
        yield 'one not caught among many' => [['escaped' => 1, 'killed' => 500], 1];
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

    public function testAnEscapedMutantIsAcceptedOnlyWithTheReasonOfThatVeryChange(): void
    {
        $this->report(['escaped' => 1, 'killed' => 3]);

        $this->limits(100, escapes: ['src/Stock/Domain/StockItem.php' => ['Plus: return $a * $b;' => 'another change']]);
        self::assertSame(1, $this->check('changed')[0]);

        $this->limits(100, escapes: ['src/Stock/Domain/StockItem.php' => ['Plus: return $a - $b;' => ' ']]);
        self::assertSame(1, $this->check('changed')[0]);

        $this->limits(100, escapes: ['src/Stock/Domain/StockItem.php' => ['Plus: return $a - $b;' => 'b is always 0 here']]);
        [$code, $output] = $this->check('changed');

        self::assertSame(0, $code);
        self::assertStringContainsString('src/Stock/Domain/StockItem.php:12: Plus (accepted: b is always 0 here)', $output);
    }

    public function testEachMutantNotCaughtIsNamedWithItsDiff(): void
    {
        $this->report(['escaped' => 1, 'uncovered' => 1]);
        $this->limits(100);

        $output = $this->check('changed')[1];

        self::assertStringContainsString("src/Stock/Domain/StockItem.php:12: Plus (its tests still pass)\n@@ @@\n-    return \$a + \$b;\n+    return \$a - \$b;", $output);
        self::assertStringContainsString("src/Stock/Domain/StockItem.php:12: Plus (no test runs this line)\n@@ @@", $output);
        self::assertStringContainsString('its key in mutationEscapes: "Plus: return $a - $b;"', $output);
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
            'diff' => "@@ @@\n-    return \$a + \$b;\n+    return \$a - \$b;",
            'mutator' => ['mutatorName' => 'Plus', 'originalFilePath' => '/app/src/Stock/Domain/StockItem.php', 'originalStartLine' => 12],
        ];
        $total = array_sum($counts);
        $missed = ($counts['escaped'] ?? 0) + ($counts['uncovered'] ?? 0);

        $this->write('report.json', [
            'stats' => ['msi' => 0 === $total ? 0 : ($total - $missed) / $total * 100],
            ...array_map(static fn (int $count): array => array_fill(0, $count, $mutant), $counts),
        ]);
    }

    /**
     * @param array<string, array<string, string>> $timeouts
     * @param array<string, array<string, string>> $escapes
     */
    private function limits(int $folder, array $timeouts = [], array $escapes = []): void
    {
        $this->write('rules.json', ['mutationMsi' => [self::STOCK => $folder], 'mutationTimeouts' => $timeouts, 'mutationEscapes' => $escapes]);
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
