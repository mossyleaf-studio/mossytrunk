<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class WorkOnPayload
{
    public function __construct(
        #[Assert\NotNull(message: 'design.current.required')]
        public ?bool $current = null,
    ) {
    }
}
