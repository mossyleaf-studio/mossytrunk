<?php

declare(strict_types=1);

namespace MossytrunkInvariants\Overlap;

use App\Integration\Application\ExternalSale;

final class Overlap
{
    /** @var array<string, list<string>> */
    private array $oneByOne = [];

    /** @var array<string, int> */
    private array $steps = [];

    /**
     * @param array<string, array{string, string, array<mixed>|null, list<ExternalSale>}> $calls
     */
    public function __construct(
        private readonly Database $database,
        private readonly Request $one,
        private readonly Request $two,
        private readonly array $calls,
    ) {
        $database->remember();
        self::waitForDatesUnlikeThoseOfTheSetup();
        foreach (array_keys($calls) as $name) {
            $database->reset();
            $refusal = $one->send($calls[$name]);
            if (null !== $refusal) {
                throw new \LogicException("The check itself is broken: « {$name} » is refused on its own: {$refusal->getMessage()}", previous: $refusal);
            }
        }
    }

    /**
     * @return array{int, list<string>}|null
     */
    public function broken(string $first, string $second): ?array
    {
        for ($step = 1, $last = $this->stepsOf($first); $step <= $last; $step = $reached + 1) {
            [$result, $refusedFirst, $refusedSecond, $reached] = $this->overlapped($first, $second, $step);
            $allowed = [$this->inTurn($first, $second), $this->inTurn($second, $first)];
            if (null !== $refusedFirst) {
                $allowed[] = $this->inTurn($second);
            }
            if (null !== $refusedSecond) {
                $allowed[] = $this->inTurn($first);
            }
            if (!\in_array($result, $allowed, true)) {
                return [min($reached, $last), $result];
            }
        }

        return null;
    }

    public function explain(string $first, string $second): string
    {
        $broken = $this->broken($first, $second);
        if (null === $broken) {
            return "ok: « {$first} » and « {$second} » at the same moment give the same result as one after the other.\n";
        }
        [$step, $result] = $broken;
        $lines = [
            "1. Request 1, « {$first} », starts and reads the database (it stops before its SQL statement {$step} of {$this->stepsOf($first)}).",
            "2. Request 2, « {$second} », runs from start to end and saves.",
            '3. Request 1 goes on with what it read and saves.',
            '',
            'Compared with request 1 then request 2 one after the other:',
            ...Database::differences($this->inTurn($first, $second), $result),
            '',
            'Compared with request 2 then request 1 one after the other:',
            ...Database::differences($this->inTurn($second, $first), $result),
        ];

        return implode("\n", $lines)."\n";
    }

    /**
     * @return array{list<string>, ?\Throwable, ?\Throwable, int}
     */
    private function overlapped(string $first, string $second, int $from): array
    {
        $this->database->reset();
        $seen = 0;
        $refusedSecond = null;
        $wentThrough = false;
        $try = function () use (&$try, &$seen, &$refusedSecond, &$wentThrough, $from, $second): void {
            if (++$seen < $from) {
                return;
            }
            Pause::$before = null;
            $refusedSecond = $this->two->send($this->calls[$second]);
            $wentThrough = !self::waitedForALock($refusedSecond);
            if (!$wentThrough) {
                Pause::$before = $try;
            }
        };
        Pause::$before = $try;
        $refusedFirst = $this->one->send($this->calls[$first]);
        Pause::$before = null;
        $reached = max($seen, $from);
        if (!$wentThrough) {
            $refusedSecond = $this->two->send($this->calls[$second]);
        }

        return [$this->database->contents(), $refusedFirst, $refusedSecond, $reached];
    }

    /**
     * @return list<string>
     */
    private function inTurn(string ...$names): array
    {
        return $this->oneByOne[implode('|', $names)] ??= (function () use ($names): array {
            $this->database->reset();
            foreach ($names as $name) {
                $this->one->send($this->calls[$name]);
            }

            return $this->database->contents();
        })();
    }

    private function stepsOf(string $name): int
    {
        return $this->steps[$name] ??= (function () use ($name): int {
            $this->database->reset();
            $steps = 0;
            Pause::$before = static function () use (&$steps): void {
                ++$steps;
            };
            $this->one->send($this->calls[$name]);
            Pause::$before = null;

            return $steps;
        })();
    }

    private static function waitForDatesUnlikeThoseOfTheSetup(): void
    {
        sleep(2);
    }

    private static function waitedForALock(?\Throwable $refusal): bool
    {
        for (; null !== $refusal; $refusal = $refusal->getPrevious()) {
            if (str_contains($refusal->getMessage(), '55P03')) {
                return true;
            }
        }

        return false;
    }
}
