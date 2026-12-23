<?php

declare(strict_types=1);

namespace App\Product\Application\UpdateCategory;

use App\Product\Application\CategoryAvailability;
use App\Product\Application\CategoryFormats;
use App\Product\Application\Variants\VariantUsage;
use App\Product\Domain\Category;
use App\Product\Domain\CategoryCode;
use App\Product\Domain\CategoryRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\VariantLabel;
use Symfony\Component\Uid\Ulid;

final readonly class UpdateCategoryHandler
{
    public function __construct(
        private CategoryRepository $categories,
        private CategoryAvailability $availability,
        private VariantUsage $usage,
        private CategoryFormats $formats,
        private Transaction $transaction,
    ) {
    }

    /**
     * @param list<string>|null $variants
     * @param list<string>|null $archivedVariants
     */
    public function __invoke(string $categoryId, string $name, string $color, ?string $code = null, ?array $variants = null, ?bool $prefixesNames = null, ?array $archivedVariants = null): void
    {
        $category = $this->categories->get(Ulid::fromString($categoryId));

        $this->availability->assertNameFree($name, $category);

        $category->rename($name);
        $category->recolor($color);
        if (null !== $code) {
            $this->recode($category, $code);
        }
        if (null !== $variants) {
            $this->redefineVariants($category, $variants);
        }
        if (null !== $prefixesNames) {
            $category->prefixNames($prefixesNames);
        }
        if (null !== $archivedVariants) {
            $category->archiveVariants($archivedVariants);
        }
        $this->transaction->saveChanges();
    }

    /**
     * @param list<string> $variants
     */
    private function redefineVariants(Category $category, array $variants): void
    {
        foreach ($category->variants() as $variant) {
            if (null === VariantLabel::find($variants, $variant)) {
                $this->usage->assertUnused($category, $variant);
            }
        }
        $this->formats->gaining($category, static fn () => $category->defineVariants($variants));
    }

    private function recode(Category $category, string $code): void
    {
        $code = CategoryCode::of($code)->value();
        $this->availability->assertCodeFree($code, $category);
        $category->recode($code);
    }
}
