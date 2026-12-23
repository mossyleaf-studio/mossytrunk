<?php

declare(strict_types=1);

namespace App\Product\Domain;

use App\Product\Domain\Exception\InvalidCategoryCode;

final readonly class CategoryCode
{
    private function __construct(private string $value)
    {
    }

    public static function of(string $code): self
    {
        $code = strtoupper(trim($code));
        if (1 !== preg_match('/^[A-Z0-9]{1,8}$/', $code)) {
            throw new InvalidCategoryCode($code);
        }

        return new self($code);
    }

    public function value(): string
    {
        return $this->value;
    }
}
