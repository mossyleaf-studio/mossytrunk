<?php

declare(strict_types=1);

namespace App\Product\Presentation\Api;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class AttachProductToDesignPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'format.required')]
        #[Assert\Ulid(message: 'format.required')]
        public string $formatId = '',
        #[Assert\NotBlank(message: 'design.required')]
        #[Assert\Ulid(message: 'design.required')]
        public string $designId = '',
    ) {
    }
}
