<?php

declare(strict_types=1);

namespace App\Integration\Presentation\Api;

use App\Shared\Domain\Limit;
use App\Shared\Presentation\Validation\BoundedList;

final readonly class UpdateConnectionPayload
{
    /**
     * @param array<string, mixed> $fields
     */
    public function __construct(
        #[BoundedList(Limit::LIST_ENTRIES)]
        public array $fields = [],
        public ?string $salesContext = null,
        public ?string $unknownItems = null,
    ) {
    }
}
