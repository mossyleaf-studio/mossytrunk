<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class LateReleasePayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'release.invalid')]
        #[Assert\Ulid(message: 'release.invalid')]
        public string $id = '',
        public ?string $choice = null,
    ) {
    }
}
