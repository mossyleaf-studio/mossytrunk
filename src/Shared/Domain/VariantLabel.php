<?php

declare(strict_types=1);

namespace App\Shared\Domain;

use App\Shared\Domain\Exception\EmptyVariant;
use App\Shared\Domain\Exception\VariantSeparatorRefused;

final class VariantLabel
{
    private const string SEPARATOR = ' · ';

    public static function clean(string $label): string
    {
        $label = trim($label);
        if ('' === $label) {
            throw new EmptyVariant();
        }

        return $label;
    }

    public static function part(string $label): string
    {
        $label = self::clean($label);
        if (self::isCombination($label)) {
            throw new VariantSeparatorRefused($label);
        }

        return $label;
    }

    public static function compose(string $format, string $option): string
    {
        return self::formatPrefix(self::part($format)).self::part($option);
    }

    public static function formatPrefix(string $format): string
    {
        return $format.self::SEPARATOR;
    }

    public static function optionSuffix(string $option): string
    {
        return self::SEPARATOR.$option;
    }

    public static function isCombination(string $label): bool
    {
        return str_contains($label, self::SEPARATOR);
    }

    /**
     * @param list<string> $formats
     *
     * @return array{?string, ?string}
     */
    public static function split(string $label, array $formats): array
    {
        if (self::isCombination($label)) {
            [$format, $option] = explode(self::SEPARATOR, $label, 2);

            return [$format, $option];
        }

        return null === self::find($formats, $label) ? [null, $label] : [$label, null];
    }

    /**
     * @param list<string> $formats
     */
    public static function sold(string $label, array $formats): string
    {
        $label = self::clean($label);
        if (!self::isCombination($label)) {
            return self::find($formats, $label) ?? $label;
        }
        [$format, $option] = explode(self::SEPARATOR, $label, 2);

        return self::compose(self::find($formats, trim($format)) ?? throw new VariantSeparatorRefused($label), $option);
    }

    /**
     * @param list<string> $labels
     * @param list<string> $formats
     *
     * @return list<string>
     */
    public static function formatsOf(array $labels, array $formats): array
    {
        $held = array_map(static fn (string $label): ?string => self::split($label, $formats)[0], $labels);

        return array_values(array_unique(array_filter($held, is_string(...))));
    }

    public static function plain(string $label): string
    {
        return str_replace(self::SEPARATOR, ' - ', $label);
    }

    public static function hasFormat(?string $label, string $format): bool
    {
        return null !== $label && (self::same($label, $format) || 0 === mb_stripos($label, self::formatPrefix(trim($format))));
    }

    /**
     * @param list<string> $formats
     */
    public static function contains(string $label, string $part, array $formats): bool
    {
        return self::same($label, $part) || array_any(self::split($label, $formats), static fn (?string $held): bool => null !== $held && self::same($held, $part));
    }

    /**
     * @param list<string> $formats
     */
    public static function hasOption(string $label, string $option, array $formats): bool
    {
        return self::same(self::split($label, $formats)[1], $option);
    }

    /**
     * @param list<string> $labels
     */
    public static function held(array $labels, string $part): ?string
    {
        $exact = self::find($labels, $part);
        if (null !== $exact) {
            return $exact;
        }
        $combination = array_find($labels, static fn (string $label): bool => self::hasFormat($label, $part));

        return null === $combination ? null : self::split($combination, [])[0];
    }

    public static function display(string $name, ?string $variant): string
    {
        return null === $variant ? $name : \sprintf('%s — %s', $name, $variant);
    }

    public static function same(?string $a, ?string $b): bool
    {
        return null === $a || null === $b ? $a === $b : mb_strtolower(trim($a)) === mb_strtolower(trim($b));
    }

    /**
     * @param list<string> $labels
     */
    public static function offers(array $labels, ?string $variant): bool
    {
        return null === $variant ? [] === $labels : null !== self::find($labels, $variant);
    }

    /**
     * @param list<string> $labels
     */
    public static function find(array $labels, string $label): ?string
    {
        return array_find($labels, static fn (string $existing): bool => self::same($existing, $label));
    }

    /**
     * @param list<string> $labels
     * @param list<string> $formats
     *
     * @return list<string>
     */
    public static function renamed(array $labels, string $from, string $to, VariantSide $side, array $formats = []): array
    {
        return array_map(static function (string $label) use ($from, $to, $side, $formats): string {
            if (self::same($label, $from)) {
                return VariantSide::Option === $side && null !== self::find($formats, $label) ? $label : $to;
            }
            [$format, $option] = self::split($label, []);
            if (null === $format || null === $option || !self::same(VariantSide::Format === $side ? $format : $option, $from)) {
                return $label;
            }

            return VariantSide::Format === $side ? self::formatPrefix($to).$option : self::formatPrefix($format).$to;
        }, $labels);
    }
}
