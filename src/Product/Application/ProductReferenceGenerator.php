<?php

declare(strict_types=1);

namespace App\Product\Application;

use App\Product\Domain\Category;
use App\Product\Domain\ProductReferenceSubject;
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

    public function generate(?Category $category, string $name): string
    {
        return $this->references->next(ReferenceKind::Product, ProductReferenceSubject::of($category, $name, $this->clock->now()));
    }

    public function suggest(?Category $category, string $name): string
    {
        return $this->references->suggestion(ReferenceKind::Product, ProductReferenceSubject::of($category, $name, $this->clock->now()));
    }
}
