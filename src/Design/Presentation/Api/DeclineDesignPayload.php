<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class DeclineDesignPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'category.required')]
        #[Assert\Ulid(message: 'category.invalid')]
        public string $categoryId = '',
    ) {
    }
}
