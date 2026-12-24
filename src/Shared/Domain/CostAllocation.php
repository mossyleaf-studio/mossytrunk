<?php

declare(strict_types=1);

namespace App\Shared\Domain;

use App\Shared\Domain\Exception\AmountOutOfRange;

final class CostAllocation
{
    /**
     * @param list<Money> $weights
     *
     * @return list<Money>
     */
    public static function proportionally(Money $amount, array $weights): array
    {
        $total = Money::sum($weights)->amount();
        if (0 === $total) {
            return self::equally($amount, \count($weights));
        }

        $shares = [];
        $remainders = [];
        foreach ($weights as $index => $weight) {
            if (abs($amount->amount()) > intdiv(\PHP_INT_MAX, max(1, abs($weight->amount())))) {
                throw new AmountOutOfRange();
            }
            $exact = $amount->amount() * $weight->amount();
            $shares[$index] = self::floorDiv($exact, $total);
            $remainders[$index] = $exact - $shares[$index] * $total;
        }
        arsort($remainders);
        $left = $amount->amount() - array_sum($shares);
        foreach (array_keys($remainders) as $index) {
            if ($left <= 0) {
                break;
            }
            ++$shares[$index];
            --$left;
        }

        return array_values(array_map(Money::cents(...), $shares));
    }

    /**
     * @return list<Money>
     */
    public static function equally(Money $amount, int $parts): array
    {
        if (0 === $parts) {
            return [];
        }

        $base = self::floorDiv($amount->amount(), $parts);
        $left = $amount->amount() - $base * $parts;

        return array_map(static fn (int $index): Money => Money::cents($base + ($index < $left ? 1 : 0)), range(0, $parts - 1));
    }

    private static function floorDiv(int $dividend, int $divisor): int
    {
        return intdiv($dividend - ((($dividend % $divisor) + $divisor) % $divisor), $divisor);
    }
}
