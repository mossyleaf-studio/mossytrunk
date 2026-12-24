<?php

declare(strict_types=1);

namespace App\Order\Presentation\Api;

use App\Order\Application\RequestedLine;
use App\Shared\Domain\Limit;
use App\Shared\Presentation\Validation\BoundedList;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class SplitOrderLinePayload
{
    /**
     * @param list<OrderLinePayload> $lines
     * @param list<string>           $alongWith
     */
    public function __construct(
        #[Assert\Count(min: 1, minMessage: 'products.atLeastOne')]
        #[BoundedList(Limit::LIST_ENTRIES)]
        public array $lines = [],
        #[BoundedList(Limit::LIST_ENTRIES, [new Assert\All([new Assert\Ulid()])])]
        public array $alongWith = [],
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
