<?php

declare(strict_types=1);

namespace App\Product\Domain;

use App\Product\Domain\Exception\InvalidTypeCode;

final readonly class TypeCode
{
    private function __construct(private string $value)
    {
    }

    public static function of(string $code): self
    {
        $code = strtoupper(trim($code));
        if (1 !== preg_match('/^[A-Z0-9]{1,8}$/', $code)) {
            throw new InvalidTypeCode($code);
        }

        return new self($code);
    }

    public function value(): string
    {
        return $this->value;
    }
}
