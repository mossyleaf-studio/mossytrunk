<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class RenameCategoryVariantPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'variant.blank')]
        public string $from = '',
        #[Assert\NotBlank(message: 'variant.blank')]
        #[Assert\Length(max: 100)]
        public string $to = '',
    ) {
    }
}
