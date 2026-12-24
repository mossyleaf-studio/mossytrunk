<?php

declare(strict_types=1);

namespace App\Order\Presentation\Api;

use App\Order\Application\AddOrderSupplies\AddOrderSupplies;
use App\Shared\Domain\Limit;
use App\Shared\Presentation\Validation\BoundedList;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class OrderSuppliesPayload
{
    /**
     * @param list<string>            $orderIds
     * @param list<SupplyLinePayload> $supplies
     */
    public function __construct(
        #[Assert\Count(min: 1, minMessage: 'orders.selectAtLeastOne')]
        #[BoundedList(Limit::SELECTION, [new Assert\All([new Assert\Ulid()])])]
        public array $orderIds = [],
        #[Assert\Count(min: 1, minMessage: 'supply.required')]
        #[BoundedList(Limit::LIST_ENTRIES)]
        public array $supplies = [],
    ) {
    }

    public function toCommand(): AddOrderSupplies
    {
        return new AddOrderSupplies($this->orderIds, array_map(static fn (SupplyLinePayload $line) => $line->toLine(), $this->supplies));
    }
}
