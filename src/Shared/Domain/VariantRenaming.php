<?php

declare(strict_types=1);

namespace App\Shared\Domain;

final class VariantRenaming
{
    /**
     * @param list<string> $labels
     * @param list<string> $formats
     *
     * @return list<string>
     */
    public static function renamed(array $labels, string $from, string $to, VariantSide $side, array $formats = []): array
    {
        return array_map(static function (string $label) use ($from, $to, $side, $formats): string {
            if (VariantLabel::same($label, $from)) {
                return VariantSide::Option === $side && null !== VariantLabel::find($formats, $label) ? $label : $to;
            }
            [$format, $option] = VariantLabel::split($label, []);
            if (null === $format || null === $option || !VariantLabel::same(VariantSide::Format === $side ? $format : $option, $from)) {
                return $label;
            }

            return VariantSide::Format === $side ? VariantLabel::formatPrefix($to).$option : VariantLabel::formatPrefix($format).$to;
        }, $labels);
    }
}
