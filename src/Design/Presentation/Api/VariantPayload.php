<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class VariantPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'variant.blank', normalizer: 'trim')]
        #[Assert\Length(max: 100)]
        public string $label = '',
    ) {
    }
}
