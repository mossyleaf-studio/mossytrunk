<?php

declare(strict_types=1);

namespace App\Product\Application\SuggestProductReference;

use App\Product\Application\ProductReferenceGenerator;
use App\Product\Domain\CategoryRepository;
use Symfony\Component\Uid\Ulid;

final readonly class SuggestProductReferenceHandler
{
    public function __construct(
        private CategoryRepository $categories,
        private ProductReferenceGenerator $references,
    ) {
    }

    public function __invoke(?Ulid $categoryId, string $name): string
    {
        return $this->references->suggest(null === $categoryId ? null : $this->categories->get($categoryId), $name);
    }
}
