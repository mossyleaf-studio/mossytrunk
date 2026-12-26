<?php

declare(strict_types=1);

namespace MossytrunkInvariants\History;

final class Generated
{
    public static function seed(): int
    {
        return (int) (getenv('SEED') ?: 20261211);
    }

    public static function count(int $default = 5_000): int
    {
        return (int) (getenv('HISTORIES') ?: $default);
    }

    /**
     * @param callable(): list<array<mixed>>                             $generate
     * @param callable(list<array<mixed>>): (string|null)                $judge
     * @param (callable(list<array<mixed>>): list<array<mixed>>)|null    $narrate
     */
    public static function firstFailure(callable $generate, callable $judge, ?int $count = null, ?int $lane = null, ?int $lanes = null, ?callable $narrate = null): ?string
    {
        $lane ??= (int) getenv('LANE');
        $lanes ??= (int) (getenv('LANES') ?: 1);
        mt_srand(self::seed());
        $histories = [];
        for ($number = 1; $number <= ($count ?? self::count()); ++$number) {
            $histories[$number] = $generate();
        }
        foreach ($histories as $number => $steps) {
            $problem = ($number - 1) % $lanes === $lane ? $judge($steps) : null;
            if (null !== $problem) {
                [$steps, $problem] = self::shrunk($steps, $problem, $judge);

                return self::told($number, null === $narrate ? $steps : $narrate($steps), $problem);
            }
        }

        return null;
    }

    /**
     * @param list<array<mixed>>                          $steps
     * @param callable(list<array<mixed>>): (string|null) $judge
     *
     * @return array{list<array<mixed>>, string}
     */
    private static function shrunk(array $steps, string $problem, callable $judge): array
    {
        for ($index = \count($steps) - 1; $index >= 0; --$index) {
            $fewer = $steps;
            array_splice($fewer, $index, 1);
            $same = $judge($fewer);
            if (null !== $same) {
                [$steps, $problem] = [$fewer, $same];
                $index = \count($steps);
            }
        }

        return [$steps, $problem];
    }

    /**
     * @param list<array<mixed>> $steps
     */
    private static function told(int $number, array $steps, string $problem): string
    {
        $lines = array_map(static fn (int $index, array $step): string => \sprintf('%d. %s', $index + 1, implode(' ', array_map(static fn (mixed $part): string => \is_string($part) ? $part : json_encode($part), $step))), array_keys($steps), $steps);

        return \sprintf("History %d of seed %d, shortened:\n%s\n=> %s", $number, self::seed(), implode("\n", $lines), $problem);
    }
}
