<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class VariantArchivingPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'variant.blank', normalizer: 'trim')]
        public string $label = '',
        #[Assert\NotNull(message: 'variant.archived.required')]
        public ?bool $archived = null,
    ) {
    }
}
