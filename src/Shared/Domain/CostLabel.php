<?php

declare(strict_types=1);

namespace App\Shared\Domain;

use App\Shared\Domain\Exception\CostLabelTooLong;

final readonly class CostLabel
{
    public const int MAX_LENGTH = 100;

    private function __construct(public string $value)
    {
    }

    public static function of(string $label): self
    {
        $label = trim($label);
        if (mb_strlen($label) > self::MAX_LENGTH) {
            throw new CostLabelTooLong(self::MAX_LENGTH);
        }

        return new self($label);
    }
}
