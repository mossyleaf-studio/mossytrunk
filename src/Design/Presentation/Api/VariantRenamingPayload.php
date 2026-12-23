<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class VariantRenamingPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'variant.blank', normalizer: 'trim')]
        public string $from = '',
        #[Assert\NotBlank(message: 'variant.blank', normalizer: 'trim')]
        #[Assert\Length(max: 100)]
        public string $to = '',
    ) {
    }
}
