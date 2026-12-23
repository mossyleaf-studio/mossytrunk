<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use App\Design\Application\CreateFormat\CreateFormat;
use App\Design\Application\UpdateFormat\UpdateFormat;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class FormatPayload
{
    /**
     * @param list<string> $variants
     * @param list<string> $adaptations
     */
    public function __construct(
        #[Assert\NotBlank(message: 'format.name.required')]
        #[Assert\Length(max: 255)]
        public string $name = '',
        #[Assert\NotBlank(message: 'category.required')]
        #[Assert\Ulid(message: 'category.invalid')]
        public ?string $categoryId = null,
        #[Assert\NotNull(message: 'sellingPrice.required')]
        #[Assert\PositiveOrZero(message: 'sellingPrice.negative')]
        public ?int $sellingPrice = null,
        #[Assert\All([new Assert\Type('string'), new Assert\NotBlank(message: 'variant.blank')])]
        public array $variants = [],
        #[Assert\All([new Assert\Type('string'), new Assert\NotBlank(message: 'adaptation.blank')])]
        #[Assert\Unique(message: 'adaptation.duplicate')]
        public array $adaptations = [],
    ) {
    }

    public function toCreate(): CreateFormat
    {
        return new CreateFormat($this->name, $this->categoryId, (int) $this->sellingPrice, $this->variants, $this->adaptations);
    }

    public function toUpdate(string $formatId): UpdateFormat
    {
        return new UpdateFormat($formatId, $this->name, $this->categoryId, (int) $this->sellingPrice, $this->variants, $this->adaptations);
    }
}
