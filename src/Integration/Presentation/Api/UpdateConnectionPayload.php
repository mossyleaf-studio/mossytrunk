<?php

declare(strict_types=1);

namespace App\Integration\Presentation\Api;

final readonly class UpdateConnectionPayload
{
    /**
     * @param array<string, mixed> $fields
     */
    public function __construct(
        public array $fields = [],
        public ?string $salesContext = null,
        public ?string $unknownItems = null,
    ) {
    }
}
