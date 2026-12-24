<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use App\Design\Application\CreateDesign\CreateDesign;
use App\Design\Application\UpdateDesign\UpdateDesign;
use App\Shared\Domain\Limit;
use App\Shared\Presentation\Validation\BoundedList;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class DesignPayload
{
    /**
     * @param list<string> $categoryIds
     * @param list<string> $variants
     */
    public function __construct(
        #[Assert\NotBlank(message: 'design.name.required')]
        #[Assert\Length(max: 255)]
        public string $name = '',
        #[Assert\Ulid(message: 'collection.invalid')]
        public ?string $collectionId = null,
        public ?string $notes = null,
        #[BoundedList(Limit::LIST_ENTRIES, [new Assert\All([new Assert\Ulid(message: 'category.invalid')])])]
        public array $categoryIds = [],
        #[BoundedList(Limit::LIST_ENTRIES, [new Assert\All([new Assert\Type('string'), new Assert\NotBlank(message: 'variant.blank'), new Assert\Length(max: 100)])])]
        public array $variants = [],
    ) {
    }

    public function toCreate(): CreateDesign
    {
        return new CreateDesign($this->name, $this->collectionId, $this->notes, $this->categoryIds, $this->variants);
    }

    public function toUpdate(string $designId): UpdateDesign
    {
        return new UpdateDesign($designId, $this->name, $this->collectionId, $this->notes);
    }
}
