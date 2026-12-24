<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\Money;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final class OrderDiscountLedger
{
    /** @var list<AppliedDiscount> */
    #[ORM\Column(type: 'applied_discounts')]
    private array $appliedDiscounts = [];

    public function book(): OrderDiscountBook
    {
        return new OrderDiscountBook($this->appliedDiscounts);
    }

    public function replace(OrderDiscountBook $book): void
    {
        $this->appliedDiscounts = $book->all();
    }

    /**
     * @param list<OrderLine> $lines
     */
    public function sharedOnto(array $lines): void
    {
        RecordedFigures::requireStorable(Money::sum(array_map(static fn (OrderLine $line): Money => $line->total(), $lines)));
        $this->appliedDiscounts = DiscountShares::onto($lines, $this->appliedDiscounts);
    }

    /**
     * @return list<AppliedDiscount>
     */
    public function all(): array
    {
        return $this->appliedDiscounts;
    }
}
