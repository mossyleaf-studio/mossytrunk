<?php

declare(strict_types=1);

namespace MossytrunkInvariants\Edits;

final class Rules
{
    private const string SEPARATOR = ' · ';

    public static function labelsSold(State $after): ?string
    {
        foreach ($after->rows as $product => $rows) {
            $sold = array_map(State::key(...), $after->products[$product]['labels']) ?: [''];
            $held = array_map(State::key(...), $rows);
            if ([] !== array_diff($held, $sold)) {
                return "{$product} holds stock under ".json_encode(array_values(array_diff($held, $sold))).', it sells '.json_encode($after->products[$product]['labels']);
            }
            if (\count(array_unique($held)) < \count($held)) {
                return "{$product} has two stock items for one label: ".json_encode($rows);
            }
            $misspelled = array_diff($rows, $after->products[$product]['labels'] ?: [null]);
            if ([] !== $misspelled) {
                return "{$product} holds stock spelled ".json_encode(array_values($misspelled)).', it sells '.json_encode($after->products[$product]['labels']);
            }
        }

        return null;
    }

    /**
     * @param array{string, ?int} $item
     */
    public static function onlyTheItemMoved(State $before, State $after, array $item, int $change, bool $counted): ?string
    {
        [$product, $nth] = $item;
        $key = State::key(null === $nth ? null : $before->products[$product]['labels'][$nth]);
        $expected = $before->stock;
        $expected[$product][$key] = $counted ? $change : ($expected[$product][$key] ?? 0) + $change;

        return self::sameUnits($expected, $after->stock) ?? self::sameOf('price history', $before->history, $after->history) ?? self::sameOf('channel prices', $before->channels, $after->channels);
    }

    /**
     * @param array{string, list<string>, string, string}|null $renaming
     */
    public static function afterEdit(State $before, State $after, ?array $renaming, bool $mayDropUnits, bool $keepsFormats): ?string
    {
        $expected = [];
        foreach ($before->products as $product => $held) {
            $renamed = static fn (string $label): string => self::renamed($label, $product, $held['formats'], $renaming);
            $sold = $after->products[$product]['labels'];
            $formats = $after->products[$product]['formats'];
            $combined = array_any($held['labels'], static fn (string $label): bool => str_contains($label, self::SEPARATOR));
            $expected[$product] = [];
            foreach ($before->stock[$product] as $label => $units) {
                $target = self::target('' === $label ? '' : $renamed((string) $label), $sold, [...$held['formats'], ...$formats], $combined);
                if (null !== $target) {
                    $expected[$product][$target] = ($expected[$product][$target] ?? 0) + $units;
                } elseif (!$mayDropUnits && 0 !== $units) {
                    return "{$units} units of {$product} « {$label} » are gone though the edit takes no label off; it now sells ".json_encode($sold);
                }
            }
            $prices = self::prices($before, $after, $product, $renamed, $keepsFormats);
            if (null !== $prices) {
                return $prices;
            }
        }

        return self::sameUnits($expected, $after->stock);
    }

    /**
     * @param list<string> $sold
     * @param list<string> $knownFormats
     */
    private static function target(string $label, array $sold, array $knownFormats, bool $combined): ?string
    {
        $keys = array_map(State::key(...), $sold);
        if ([] === $keys) {
            return '';
        }
        if ('' === $label) {
            return array_find($keys, static fn (string $key): bool => null !== State::split($key, $knownFormats)[1]) ?? $keys[0];
        }
        $label = State::key($label);
        if (\in_array($label, $keys, true)) {
            return $label;
        }
        if (str_contains($label, self::SEPARATOR)) {
            [$format, $variant] = explode(self::SEPARATOR, $label, 2);
            if (\in_array($format, $keys, true)) {
                return $format;
            }

            return \in_array($variant, $keys, true) ? $variant : null;
        }

        return $combined ? null : array_find($keys, static fn (string $key): bool => str_contains($key, self::SEPARATOR) && \in_array($label, explode(self::SEPARATOR, $key, 2), true));
    }

    /**
     * @param list<string>                                     $formats
     * @param array{string, list<string>, string, string}|null $renaming
     */
    private static function renamed(string $label, string $product, array $formats, ?array $renaming): string
    {
        $label = State::key($label);
        if (null === $renaming || !\in_array($product, $renaming[1], true)) {
            return $label;
        }
        [$side, , $from, $to] = $renaming;
        [$from, $to] = [State::key($from), State::key($to)];
        if ('format' === $side) {
            if ($label === $from) {
                return $to;
            }

            return str_starts_with($label, $from.self::SEPARATOR) ? $to.substr($label, \strlen($from)) : $label;
        }
        if ($label === $from) {
            return null === State::split($from, $formats)[0] ? $to : $label;
        }

        return str_ends_with($label, self::SEPARATOR.$from) ? substr($label, 0, -\strlen($from)).$to : $label;
    }

    /**
     * @param \Closure(string): string $renamed
     */
    private static function prices(State $before, State $after, string $product, \Closure $renamed, bool $keepsFormats): ?string
    {
        $held = $before->products[$product];
        $now = $after->products[$product];
        $formerly = State::parts($held['labels'], $held['formats'], 0);
        $formats = State::parts($now['labels'], $now['formats'], 0);
        $priced = static fn (State $state, string $format): array => ['history' => $state->history[$product][$format] ?? [], 'channels' => $state->channels[$product][$format] ?? []];
        $expected = [];
        foreach ($formerly as $format) {
            $format = (string) $format;
            $kept = $renamed($format);
            if (\in_array($kept, $formats, true)) {
                $expected[$kept] = $priced($before, $format);
            } elseif ($keepsFormats) {
                return "{$product} lost its format « {$format} »: it sells ".json_encode($now['labels']);
            }
        }
        if ([] === $formerly) {
            foreach ($formats ?: [''] as $format) {
                $expected[$format] = $priced($before, '');
            }
        } elseif ([] === $formats) {
            $current = [];
            foreach ($formerly as $format) {
                $history = $before->history[$product][$format] ?? $before->history[$product][''] ?? [];
                $current[$format] = $history[array_key_last($history)][1] ?? $held['headline'];
            }
            $cheapest = array_map(static fn (string $format): array => $priced($before, $format), array_map(strval(...), array_keys($current, min($current), true)));
            if (!\in_array($priced($after, ''), $cheapest, true)) {
                return "{$product} lost its last format: expected the prices of its cheapest, ".json_encode($cheapest[0]).', found '.json_encode($priced($after, ''));
            }
        }
        foreach ($expected as $format => $prices) {
            if ($priced($after, (string) $format) !== $prices) {
                return "{$product} « {$format} » prices: expected ".json_encode($prices).', found '.json_encode($priced($after, (string) $format));
            }
        }

        return null;
    }

    /**
     * @param array<string, array<string, int>> $expected
     * @param array<string, array<string, int>> $found
     */
    private static function sameUnits(array $expected, array $found): ?string
    {
        $held = static function (array $units): array {
            $units = array_filter($units, static fn (int $quantity): bool => 0 !== $quantity);
            ksort($units);

            return $units;
        };
        foreach ($expected as $product => $units) {
            if ($held($units) !== $held($found[$product])) {
                return "{$product} units: expected ".json_encode($held($units)).', found '.json_encode($held($found[$product]));
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $expected
     * @param array<string, mixed> $found
     */
    private static function sameOf(string $what, array $expected, array $found): ?string
    {
        foreach ($expected as $product => $value) {
            if ($value !== $found[$product]) {
                return "{$product} {$what}: expected ".json_encode($value).', found '.json_encode($found[$product]);
            }
        }

        return null;
    }
}
