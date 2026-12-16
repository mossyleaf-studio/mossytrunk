<?php

declare(strict_types=1);

namespace App\Product\Application;

use App\Product\Domain\Exception\TypeAlreadyExists;
use App\Product\Domain\Exception\TypeCodeAlreadyUsed;
use App\Product\Domain\ProductType;
use App\Product\Domain\ProductTypeRepository;

final readonly class ProductTypeAvailability
{
    public function __construct(private ProductTypeRepository $types)
    {
    }

    public function assertNameFree(string $name, ?ProductType $owner = null): void
    {
        $holder = $this->types->findByName($name);
        if (null !== $holder && (null === $owner || !$holder->id()->equals($owner->id()))) {
            throw new TypeAlreadyExists(trim($name));
        }
    }

    public function assertCodeFree(string $code, ?ProductType $owner = null): void
    {
        if ($code !== $owner?->code() && $this->types->codeExists($code)) {
            throw new TypeCodeAlreadyUsed($code);
        }
    }
}
