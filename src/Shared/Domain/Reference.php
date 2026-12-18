<?php

declare(strict_types=1);

namespace App\Shared\Domain;

use App\Shared\Domain\Exception\EmptyReference;
use App\Shared\Domain\Exception\ReferenceTooLong;

final readonly class Reference
{
    public const int MAX_LENGTH = 64;

    private function __construct(public string $value)
    {
    }

    public static function of(string $reference): self
    {
        $reference = trim($reference);
        if ('' === $reference) {
            throw new EmptyReference();
        }
        if (mb_strlen($reference) > self::MAX_LENGTH) {
            throw new ReferenceTooLong(self::MAX_LENGTH);
        }

        return new self($reference);
    }
}
