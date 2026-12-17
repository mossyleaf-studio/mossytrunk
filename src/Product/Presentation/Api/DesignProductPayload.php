<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class DesignProductPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'gabarit.required')]
        #[Assert\Ulid(message: 'gabarit.required')]
        public string $gabaritId = '',
        #[Assert\NotBlank(message: 'collection.invalid', allowNull: true)]
        #[Assert\Ulid(message: 'collection.invalid')]
        public ?string $collectionId = null,
    ) {
    }
}
