<?php

declare(strict_types=1);

namespace App\Sales\Presentation\Api;

use App\Shared\Domain\Limit;
use App\Shared\Presentation\Validation\BoundedList;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ChannelSuppliesPayload
{
    /**
     * @param list<string> $supplyIds
     */
    public function __construct(
        #[BoundedList(Limit::LIST_ENTRIES, [new Assert\All([new Assert\Ulid()])])]
        public array $supplyIds = [],
    ) {
    }
}
