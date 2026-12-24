<?php

declare(strict_types=1);

namespace App\Product\Domain;

use App\Product\Domain\Exception\VariantLabelTooLong;
use App\Product\Domain\Exception\VariantTooLong;
use App\Shared\Domain\VariantLabel;

final class VariantLengths
{
    /**
     * @param list<string> $labels
     * @param list<string> $kept
     */
    public static function assertFit(array $labels, array $kept): void
    {
        self::assertStorable($labels);
        $known = self::parts($kept);
        foreach (self::parts($labels) as $part) {
            if (mb_strlen($part) > VariantLabel::MAX_LENGTH && null === VariantLabel::find($known, $part)) {
                throw new VariantTooLong();
            }
        }
    }

    /**
     * @param list<string> $labels
     */
    public static function assertStorable(array $labels): void
    {
        if (array_any($labels, static fn (string $label): bool => mb_strlen(trim($label)) > VariantLabel::MAX_LABEL_LENGTH)) {
            throw new VariantLabelTooLong();
        }
    }

    /**
     * @param list<string> $labels
     *
     * @return list<string>
     */
    private static function parts(array $labels): array
    {
        $parts = array_merge([], ...array_map(static fn (string $label): array => VariantLabel::split($label, []), $labels));

        return array_values(array_map(trim(...), array_filter($parts, is_string(...))));
    }
}
