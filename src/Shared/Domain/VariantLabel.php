<?php

declare(strict_types=1);

namespace App\Shared\Domain;

use App\Shared\Domain\Exception\EmptyVariant;
use App\Shared\Domain\Exception\VariantControlCharacter;
use App\Shared\Domain\Exception\VariantSeparatorRefused;

final class VariantLabel
{
    public const int MAX_LENGTH = 100;

    public const int MAX_LABEL_LENGTH = 255;

    private const string SEPARATOR = ' · ';

    public static function clean(string $label): string
    {
        $label = trim($label);
        if ('' === $label) {
            throw new EmptyVariant();
        }
        if (1 === preg_match('/\p{Cc}/u', $label)) {
            throw new VariantControlCharacter();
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
        while (self::isCombination($label)) {
            $label = str_replace(self::SEPARATOR, ' - ', $label);
        }

        return $label;
    }

    public static function formatKey(string $format): string
    {
        return mb_convert_case(trim($format), \MB_CASE_FOLD_SIMPLE);
    }

    /**
     * @return list<string>
     */
    public static function formatKeys(string $label): array
    {
        $parts = explode(self::SEPARATOR, $label);
        $prefixes = array_map(static fn (int $length): string => implode(self::SEPARATOR, \array_slice($parts, 0, $length)), range(1, \count($parts)));

        return array_map(self::formatKey(...), $prefixes);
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

    /**
     * @param list<string> $labels
     * @param list<string> $formats
     * @param list<string> $archivedFormats
     * @param list<string> $hiddenOptions
     *
     * @return list<string>
     */
    public static function active(array $labels, array $formats, array $archivedFormats, array $hiddenOptions): array
    {
        return array_values(array_filter($labels, static fn (string $label): bool => !array_any($archivedFormats, static fn (string $format): bool => self::hasFormat($label, $format))
            && !array_any($hiddenOptions, static fn (string $option): bool => self::hasOption($label, $option, $formats))));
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
}
