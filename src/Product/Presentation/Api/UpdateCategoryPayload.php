<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use App\Shared\Domain\Limit;
use App\Shared\Presentation\Validation\BoundedList;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class UpdateCategoryPayload
{
    /**
     * @param list<string>|null       $variants
     * @param list<string>|null       $archivedVariants
     * @param array<string, int>|null $usualPrices
     */
    public function __construct(
        #[Assert\NotBlank(message: 'category.name.required')]
        #[Assert\Length(max: 100)]
        public string $name = '',
        #[Assert\NotBlank(message: 'category.color.required')]
        #[Assert\Regex(pattern: '/^#[0-9a-fA-F]{6}$/', message: 'category.color.required')]
        public string $color = '',
        #[Assert\Regex(pattern: '/^\s*[A-Za-z0-9]{1,8}\s*$/', message: 'category.code.invalid')]
        public ?string $code = null,
        #[BoundedList(Limit::LIST_ENTRIES, [new Assert\All([new Assert\Type('string'), new Assert\NotBlank(message: 'variant.blank'), new Assert\Length(max: 100)])])]
        public ?array $variants = null,
        public ?bool $prefixesNames = null,
        #[BoundedList(Limit::LIST_ENTRIES, [new Assert\All([new Assert\Type('string'), new Assert\NotBlank(message: 'variant.blank'), new Assert\Length(max: 100)])])]
        public ?array $archivedVariants = null,
        #[BoundedList(Limit::LIST_ENTRIES, [new Assert\All([new Assert\Type('int'), new Assert\PositiveOrZero(message: 'sellingPrice.negative'), new Assert\LessThanOrEqual(Limit::AMOUNT, message: 'amount.tooLarge')])])]
        public ?array $usualPrices = null,
    ) {
    }
}
