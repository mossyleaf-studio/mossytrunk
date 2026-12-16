<?php

declare(strict_types=1);

namespace App\Presentation\Api\Design;

use App\Application\Design\CreateGabarit\CreateGabarit;
use App\Application\Design\UpdateGabarit\UpdateGabarit;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class GabaritPayload
{
    /**
     * @param list<string> $variants
     * @param list<string> $adaptations
     */
    public function __construct(
        #[Assert\NotBlank(message: 'template.name.required')]
        #[Assert\Length(max: 255)]
        public string $name = '',
        #[Assert\NotBlank(message: 'productType.required')]
        #[Assert\Ulid(message: 'productType.invalid')]
        public ?string $typeId = null,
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

    public function toCreate(): CreateGabarit
    {
        return new CreateGabarit($this->name, $this->typeId, (int) $this->sellingPrice, $this->variants, $this->adaptations);
    }

    public function toUpdate(string $gabaritId): UpdateGabarit
    {
        return new UpdateGabarit($gabaritId, $this->name, $this->typeId, (int) $this->sellingPrice, $this->variants, $this->adaptations);
    }
}
