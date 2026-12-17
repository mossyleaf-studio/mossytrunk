<?php

declare(strict_types=1);

namespace App\Reference\Presentation\Api;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ChangeReferenceFormatPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'reference.template.required')]
        public string $template = '',
        public bool $applyToExisting = false,
    ) {
    }
}
