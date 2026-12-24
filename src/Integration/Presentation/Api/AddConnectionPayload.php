<?php

declare(strict_types=1);

namespace App\Integration\Presentation\Api;

use App\Shared\Domain\Limit;
use App\Shared\Presentation\Validation\BoundedList;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class AddConnectionPayload
{
    /**
     * @param array<string, mixed> $fields
     */
    public function __construct(
        #[Assert\NotBlank(message: 'service.required')]
        public string $service = '',
        #[BoundedList(Limit::LIST_ENTRIES)]
        public array $fields = [],
        public ?string $salesContext = null,
        public ?string $unknownItems = null,
    ) {
    }
}
