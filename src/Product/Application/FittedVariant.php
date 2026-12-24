<?php

declare(strict_types=1);

namespace App\Product\Application;

use App\Shared\Domain\VariantLabel;

final class FittedVariant
{
    /**
     * @param list<string> $formats
     */
    public static function of(string $label, array $formats): string
    {
        if (!VariantLabel::isCombination($label)) {
            return self::shortened($label);
        }
        [$format, $option] = VariantLabel::split($label, []);
        $known = VariantLabel::find($formats, (string) $format);

        return null === $known ? self::shortened(VariantLabel::plain($label)) : VariantLabel::compose($known, self::shortened(VariantLabel::plain((string) $option)));
    }

    private static function shortened(string $part): string
    {
        if (mb_strlen($part) <= VariantLabel::MAX_LENGTH) {
            return $part;
        }
        $hash = hash('crc32b', mb_strtolower($part));

        return rtrim(mb_substr($part, 0, VariantLabel::MAX_LENGTH - \strlen($hash) - 1)).'~'.$hash;
    }
}
