<?php

declare(strict_types=1);

namespace App\Stock\Domain;

final readonly class ItemHistory
{
    /** @var list<StockCheckLine> */
    private array $lines;

    /**
     * @param list<StockCheckLine> $lines
     */
    public function __construct(array $lines, private int $onHand)
    {
        usort($lines, static fn (StockCheckLine $a, StockCheckLine $b): int => $a->checkId()->compare($b->checkId()) ?: $b->id()->compare($a->id()));
        $this->lines = $lines;
    }

    /**
     * @param list<Movement> $kept
     * @param list<Movement> $removed
     *
     * @return array{onHand: int, lines: list<array{StockCheckLine, int, int}>}
     */
    public function without(array $kept, array $removed): array
    {
        $cameIn = $this->cameIn([...$kept, ...$removed]);
        [$drawn, $open] = $this->read($kept, $cameIn);
        $lines = [];
        foreach ($this->lines as $index => $line) {
            $lines[] = [$line, $cameIn[$index] - $drawn[$index], $open[$index]];
        }

        return ['onHand' => $cameIn[\count($this->lines)] - $drawn[\count($this->lines)], 'lines' => $lines];
    }

    /**
     * @param list<Movement> $movements
     *
     * @return list<int>
     */
    public function cameIn(array $movements): array
    {
        [$drawn] = $this->read($movements);

        return array_map(fn (int $index, int $units): int => ($index < \count($this->lines) ? $this->lines[$index]->expected() : $this->onHand) + $units, array_keys($drawn), $drawn);
    }

    /**
     * @param list<Movement> $movements
     * @param list<int>|null $cameIn
     *
     * @return array{list<int>, list<int>}
     */
    private function read(array $movements, ?array $cameIn = null): array
    {
        usort($movements, static fn (Movement $a, Movement $b): int => $a->moment->compare($b->moment));
        $drawn = array_fill(0, \count($this->lines) + 1, 0);
        $open = [];
        foreach ($movements as $movement) {
            while (\count($open) < \count($this->lines) && $this->lines[\count($open)]->checkId()->compare($movement->moment) < 0) {
                $open[] = $this->gap(\count($open), $drawn, $cameIn);
            }
            $explained = $this->explain($movement, $open);
            $open = array_map(static fn (int $units, int $taken): int => $units - $taken, $open, $explained);
            $drawn[$this->countOf($movement)] += $movement->units - array_sum($explained);
        }
        while (\count($open) < \count($this->lines)) {
            $open[] = $this->gap(\count($open), $drawn, $cameIn);
        }

        return [array_values($drawn), $open];
    }

    /**
     * @param array<int, int> $drawn
     * @param list<int>|null  $cameIn
     */
    private function gap(int $index, array $drawn, ?array $cameIn): int
    {
        $line = $this->lines[$index];
        $expected = null === $cameIn ? $line->expected() : $cameIn[$index] - $drawn[$index];

        return max(0, $expected - $line->counted() - $line->dismissedUnits());
    }

    /**
     * @param list<int> $open
     *
     * @return list<int>
     */
    private function explain(Movement $movement, array $open): array
    {
        $taken = array_fill(0, \count($open), 0);
        $wanted = $movement->units;
        for ($index = \count($open) - 1; null !== $movement->eventId && $index >= 0; --$index) {
            if ($this->lines[$index]->explains($movement->eventId, $movement->moment, $movement->item)) {
                $taken[$index] = min($wanted, $open[$index]);
                $wanted -= $taken[$index];
            }
        }

        return array_values($taken);
    }

    private function countOf(Movement $movement): int
    {
        $after = array_filter($this->lines, static fn (StockCheckLine $line): bool => $line->checkId()->compare($movement->countedSince) > 0);

        return array_find_key($after, static fn (StockCheckLine $line): bool => $line->covers($movement->moment, $movement->item)) ?? array_key_first($after) ?? \count($this->lines);
    }
}
