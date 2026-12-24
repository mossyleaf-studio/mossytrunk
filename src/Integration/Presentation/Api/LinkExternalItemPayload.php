<?php

declare(strict_types=1);

namespace App\Integration\Presentation\Api;

use App\Order\Application\RequestedLine;
use App\Order\Presentation\Api\OrderLinePayload;
use App\Shared\Domain\Limit;
use App\Shared\Presentation\Validation\BoundedList;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class LinkExternalItemPayload
{
    /**
     * @param list<OrderLinePayload> $lines
     */
    public function __construct(
        #[Assert\Count(min: 1, minMessage: 'products.atLeastOne')]
        #[BoundedList(Limit::LIST_ENTRIES)]
        public array $lines = [],
    ) {
    }

    /**
     * @return list<RequestedLine>
     */
    public function requestedLines(): array
    {
        return array_map(static fn (OrderLinePayload $line): RequestedLine => $line->toRequestedLine(), $this->lines);
    }
}
