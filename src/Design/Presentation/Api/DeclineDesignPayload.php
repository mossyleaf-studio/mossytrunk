<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class DeclineDesignPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'gabarit.required')]
        #[Assert\Ulid(message: 'gabarit.required')]
        public string $gabaritId = '',
    ) {
    }
}
