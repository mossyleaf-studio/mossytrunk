<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class MossyDewProjectPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'mossydew.project.required')]
        #[Assert\Ulid(message: 'mossydew.project.required')]
        public string $projectId = '',
    ) {
    }
}
