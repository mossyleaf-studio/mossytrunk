<?php

declare(strict_types=1);

namespace App\Product\Domain;

use App\Shared\Domain\Reference;
use App\Shared\Domain\VariantLabel;

final class Sku
{
    public const string SEPARATOR = '-';

    public const int MAX_LENGTH = Reference::MAX_LENGTH + 1 + VariantLabel::MAX_LABEL_LENGTH;

    public static function of(string $reference, ?string $variant): string
    {
        return null === $variant ? $reference : $reference.self::SEPARATOR.$variant;
    }
}
