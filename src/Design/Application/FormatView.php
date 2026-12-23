<?php

declare(strict_types=1);

namespace App\Design\Application;

use App\Design\Domain\Format;

final readonly class FormatView
{
    /**
     * @param list<string> $variants
     * @param list<string> $adaptations
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $categoryId,
        public string $categoryName,
        public int $sellingPrice,
        public array $variants,
        public array $adaptations,
    ) {
    }

    public static function of(Format $format): self
    {
        return new self(
            (string) $format->id(),
            $format->name(),
            (string) $format->category()->id(),
            $format->category()->name(),
            $format->sellingPrice()->amount(),
            $format->variants(),
            $format->adaptations(),
        );
    }
}
