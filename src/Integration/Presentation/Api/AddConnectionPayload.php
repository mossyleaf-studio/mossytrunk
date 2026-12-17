<?php

declare(strict_types=1);

namespace App\Integration\Presentation\Api;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class AddConnectionPayload
{
    /**
     * @param array<string, mixed> $fields
     */
    public function __construct(
        #[Assert\NotBlank(message: 'service.required')]
        public string $service = '',
        public array $fields = [],
        public ?string $salesContext = null,
        public ?string $unknownItems = null,
    ) {
    }
}
