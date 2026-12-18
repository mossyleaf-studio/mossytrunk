<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Shared\Domain\Reference;
use App\Shared\Domain\SellableItem;
use Symfony\Component\Uid\Ulid;

final readonly class OrderDiscountDesk
{
    public function __construct(
        private Order $order,
        private OrderDiscountLedger $ledger,
    ) {
    }

    /**
     * @param list<AppliedDiscount> $discounts
     */
    public function apply(array $discounts): void
    {
        $this->ledger->replace(new OrderDiscountBook($discounts)->within($this->order->lineSet()->total()));
        $this->order->recordFigures();
    }

    public function settleCharge(Money $charged, string $label): void
    {
        $this->order->requireOpen();
        $this->settle($this->ledger->book()->chargedAs($this->order->lineSet()->total(), $charged, $label));
    }

    /**
     * @param callable(\DateTimeImmutable): AppliedDiscount $grantOn
     */
    public function grant(callable $grantOn): void
    {
        $this->order->requireOpen();
        $this->settle($this->ledger->book()->granting($grantOn($this->order->placedAt()), Reference::of($this->order->reference())));
    }

    public function withdraw(Ulid $ruleId): void
    {
        $this->order->requireOpen();
        $this->settle($this->ledger->book()->withdrawing($ruleId));
    }

    /**
     * @param list<AppliedDiscount> $calculated
     */
    public function cover(array $calculated): bool
    {
        $covered = $this->ledger->book()->covering($calculated);
        if ($covered->sameAs($this->ledger->book())) {
            return false;
        }
        $this->ledger->replace($covered);
        $this->order->recordFigures();

        return true;
    }

    public function raisePrices(ItemKey $key, Money $unitPrice, string $discountLabel): void
    {
        $raised = $this->order->lineSet()->raiseTo($key, $unitPrice);
        if ($raised->isPositive()) {
            $this->ledger->replace($this->ledger->book()->labelled($discountLabel, $raised));
        }
        $this->order->recordFigures();
    }

    public function moveSales(ItemKey $from, SellableItem $to): void
    {
        $lines = $this->order->lineSet();
        $lines->move($lines->matching($from), $to);
        $target = $to->key();
        if (null !== $target) {
            $this->ledger->replace($this->ledger->book()->salesMoved($from, $target));
        }
        $this->order->recordFigures();
    }

    /**
     * @param list<OrderedItem>     $items
     * @param list<AppliedDiscount> $ruleDiscounts
     * @param list<Ulid>            $alongWith
     */
    public function splitLine(Ulid $lineId, array $items, array $ruleDiscounts, string $discountLabel, array $alongWith): void
    {
        $this->order->requireOpen();
        $lines = $this->order->lineSet();
        $split = $lines->toSplit($lineId, $alongWith);
        $gap = LineSplit::gap($split, $items);

        $lines->replace($split, $items);
        if ($gap->isPositive()) {
            $this->ledger->replace($this->ledger->book()->withGap($gap, $ruleDiscounts, $discountLabel));
        }
        $this->order->recordFigures();
    }

    private function settle(OrderDiscountBook $book): void
    {
        $this->apply($book->settled($this->order->lineSet()->total())->all());
    }
}
