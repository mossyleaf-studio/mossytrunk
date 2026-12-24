<?php

declare(strict_types=1);

namespace App\Order\Presentation\Api;

use App\Shared\Domain\Limit;
use App\Shared\Presentation\Validation\BoundedList;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class OrderSelectionPayload
{
    /**
     * @param list<string> $orderIds
     */
    public function __construct(
        #[Assert\Count(min: 1, minMessage: 'orders.selectAtLeastOne')]
        #[BoundedList(Limit::SELECTION, [new Assert\All([new Assert\Ulid()])])]
        public array $orderIds = [],
    ) {
    }
}
