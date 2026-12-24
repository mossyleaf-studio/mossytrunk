<?php

declare(strict_types=1);

namespace App\Identity\Domain;

use App\Identity\Domain\Exception\InvalidThemeColor;

final readonly class Theme
{
    private function __construct(
        public string $background,
        public string $accent,
    ) {
    }

    public static function of(string $background, string $accent): self
    {
        return new self(self::hexColor($background), self::hexColor($accent));
    }

    private static function hexColor(string $color): string
    {
        $color = mb_strtolower(trim($color));
        if (1 !== preg_match('/^#[0-9a-f]{6}$/', $color)) {
            throw new InvalidThemeColor($color);
        }

        return $color;
    }
}
