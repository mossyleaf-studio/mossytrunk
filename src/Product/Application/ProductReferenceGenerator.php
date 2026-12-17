<?php

declare(strict_types=1);

namespace App\Product\Application;

use App\Product\Domain\ProductReferenceSubject;
use App\Product\Domain\ProductType;
use App\Reference\Application\ReferenceGenerator;
use App\Reference\Domain\ReferenceKind;
use Psr\Clock\ClockInterface;

final readonly class ProductReferenceGenerator
{
    public function __construct(
        private ReferenceGenerator $references,
        private ClockInterface $clock,
    ) {
    }

    public function generate(?ProductType $type, string $name): string
    {
        return $this->references->next(ReferenceKind::Product, ProductReferenceSubject::of($type, $name, $this->clock->now()));
    }

    public function suggest(?ProductType $type, string $name): string
    {
        return $this->references->suggestion(ReferenceKind::Product, ProductReferenceSubject::of($type, $name, $this->clock->now()));
    }
}
