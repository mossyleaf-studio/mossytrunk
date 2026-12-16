<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Identity\Workspace;
use App\Domain\Order\Exception\DiscountAlreadyGranted;
use App\Domain\Order\Exception\DiscountExceedsSubtotal;
use App\Domain\Order\Exception\EmptyOrder;
use App\Domain\Order\Exception\NegativePostage;
use App\Domain\Order\Exception\OrderAlreadyRefunded;
use App\Domain\Order\Exception\OrderOutsideEvent;
use App\Domain\Order\Exception\OrdersNotMergeable;
use App\Domain\Order\Exception\RefundedOrderLocked;
use App\Domain\Order\Exception\SupplyNotOnChannel;
use App\Domain\Reference\Referenced;
use App\Domain\Reference\ReferenceSubject;
use App\Domain\Shared\AppliedDiscount;
use App\Domain\Shared\Exception\NegativeAmount;
use App\Domain\Shared\Exception\NotFound;
use App\Domain\Shared\Money;
use App\Domain\Shared\OptionalText;
use App\Domain\Shared\OrderCharge;
use App\Domain\Shared\SellableItem;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: '`order`')]
#[ORM\Index(name: 'order_workspace_placed_at_idx', columns: ['workspace_id', 'placed_at'])]
#[ORM\Index(name: 'order_rule_discount_workspace_idx', columns: ['workspace_id', 'id'], options: ['where' => 'jsonb_path_exists(applied_discounts, \'$[*]?(@."ruleId".type() == "string")\'::jsonpath)'])]
#[ORM\UniqueConstraint(name: 'order_workspace_reference', columns: ['workspace_id', 'reference'])]
class Order implements Referenced
{
    public const string MANUAL = 'manual';

    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\Column(length: 64)]
    private string $reference;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\Column(type: UlidType::NAME, nullable: true)]
    private ?Ulid $eventId;

    #[ORM\Column(type: UlidType::NAME, nullable: true)]
    private ?Ulid $channelId = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $placedAt;

    /** @var Collection<int, OrderLine> */
    #[ORM\OneToMany(targetEntity: OrderLine::class, mappedBy: 'order', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $lines;

    /** @var Collection<int, OrderSupply> */
    #[ORM\OneToMany(targetEntity: OrderSupply::class, mappedBy: 'order', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $supplies;

    /** @var list<AppliedDiscount> */
    #[ORM\Column(type: 'applied_discounts')]
    private array $appliedDiscounts = [];

    #[ORM\Column(length: 32)]
    private string $source;

    /** @var Collection<int, ImportedSale> */
    #[ORM\OneToMany(targetEntity: ImportedSale::class, mappedBy: 'order', cascade: ['persist'])]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $importedSales;

    #[ORM\Column(length: 16, nullable: true, enumType: PaymentMethod::class)]
    private ?PaymentMethod $paymentMethod = null;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'shipping_')]
    private Money $shipping;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $refundedAt = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $cancelled = false;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $checkedAt = null;

    /** @var list<array{label: string, amount: int}> */
    #[ORM\Column(type: Types::JSON, options: ['default' => '[]'])]
    private array $channelCharges = [];

    #[ORM\Embedded(class: Money::class, columnPrefix: 'postage_')]
    private Money $postage;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'subtotal_')]
    private Money $subtotal;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'discount_total_')]
    private Money $discountTotal;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'total_')]
    private Money $total;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'cost_of_goods_')]
    private Money $costOfGoods;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'supplies_cost_')]
    private Money $suppliesCost;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'channel_costs_')]
    private Money $channelCosts;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    private function __construct(string $reference, Workspace $workspace, ?EventReference $event, \DateTimeImmutable $placedAt, string $source, ?Ulid $channelId)
    {
        if (null !== $event && !$event->covers($placedAt)) {
            throw new OrderOutsideEvent($event->name, $placedAt);
        }

        $this->id = new Ulid();
        $this->reference = $reference;
        $this->eventId = $event?->id;
        $this->channelId = $channelId;
        $this->workspace = $workspace;
        $this->shipping = Money::zero();
        $this->postage = Money::zero();
        $this->channelCosts = Money::zero();
        $this->placedAt = $placedAt;
        $this->source = $source;
        $this->lines = new ArrayCollection();
        $this->supplies = new ArrayCollection();
        $this->importedSales = new ArrayCollection();
    }

    public static function place(string $reference, Workspace $workspace, EventReference $event, \DateTimeImmutable $placedAt, Basket $basket, ?Ulid $channelId, ChannelChargePolicy $charges): self
    {
        $order = new self($reference, $workspace, $event, $placedAt, self::MANUAL, $channelId);
        $order->fillWith($basket, $charges);

        return $order;
    }

    public static function placeOn(string $reference, Ulid $channelId, Workspace $workspace, \DateTimeImmutable $placedAt, Basket $basket, ChannelChargePolicy $charges): self
    {
        $order = new self($reference, $workspace, null, $placedAt, self::MANUAL, $channelId);
        $order->fillWith($basket, $charges);

        return $order;
    }

    public function annotate(?string $note): void
    {
        $this->note = OptionalText::of($note);
    }

    public function note(): ?string
    {
        return $this->note;
    }

    /**
     * @param list<OrderedItem> $items
     */
    public static function imported(string $reference, Workspace $workspace, ?EventReference $event, ?Ulid $channelId, array $items, ImportedReceipt $receipt, ChannelChargePolicy $charges): self
    {
        $order = new self($reference, $workspace, $event, $receipt->placedAt, $receipt->source, $channelId);
        $order->stock($items);
        $order->importedSales->add(new ImportedSale($order, $receipt->source, $receipt->externalId, $receipt->reference, $receipt->paymentMethod, $receipt->fee));
        $order->paymentMethod = $receipt->paymentMethod;
        $order->shipping = $receipt->shipping;

        $gap = $order->linesTotal()->subtract($receipt->charged);
        if ($gap->isPositive()) {
            $order->applyDiscounts(OrderDiscounts::explaining($gap, $receipt->ruleDiscounts, $receipt->discountLabel));
        }
        $order->chargeChannelCosts($charges);

        return $order;
    }

    public function subtotal(): Money
    {
        return $this->subtotal;
    }

    public function discountTotal(): Money
    {
        return $this->discountTotal;
    }

    public function total(): Money
    {
        return $this->total;
    }

    public function shipping(): Money
    {
        return $this->shipping;
    }

    public function costOfGoods(): Money
    {
        return $this->costOfGoods;
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function reference(): string
    {
        return $this->reference;
    }

    public function referenceSubject(): ReferenceSubject
    {
        return ReferenceSubject::at($this->placedAt);
    }

    public function changeReference(string $reference): void
    {
        $this->reference = $reference;
    }

    public function channelId(): ?Ulid
    {
        return $this->channelId;
    }

    public function eventId(): ?Ulid
    {
        return $this->eventId;
    }

    public function placedAt(): \DateTimeImmutable
    {
        return $this->placedAt;
    }

    public function source(): string
    {
        return $this->source;
    }

    /**
     * @return list<ImportedSale>
     */
    public function importedSales(): array
    {
        return array_values($this->importedSales->toArray());
    }

    public function settleSaleFee(string $source, string $externalId, Money $fee, ChannelChargePolicy $charges): void
    {
        if ($fee->isNegative()) {
            throw new NegativeAmount('payment_fee');
        }

        foreach ($this->importedSales as $sale) {
            if ($sale->isFrom($source, $externalId)) {
                $sale->settleFee($fee);
            }
        }
        $this->chargeChannelCosts($charges);
    }

    public function saleFees(): ?Money
    {
        return SaleFees::total($this->importedSales);
    }

    public function refund(\DateTimeImmutable $refundedAt): void
    {
        if (OrderStatus::Open !== $this->status()) {
            throw new OrderAlreadyRefunded($this->reference);
        }

        $this->refundedAt = $refundedAt;
    }

    public function cancel(\DateTimeImmutable $cancelledAt): void
    {
        $this->refund($cancelledAt);
        $this->cancelled = true;
    }

    public function isCancelled(): bool
    {
        return OrderStatus::Cancelled === $this->status();
    }

    public function isRefunded(): bool
    {
        return OrderStatus::Open !== $this->status();
    }

    public function refundedAt(): ?\DateTimeImmutable
    {
        return $this->refundedAt;
    }

    public function check(\DateTimeImmutable $checkedAt): void
    {
        $this->checkedAt ??= $checkedAt;
    }

    public function uncheck(): void
    {
        $this->checkedAt = null;
    }

    public function checkedAt(): ?\DateTimeImmutable
    {
        return $this->checkedAt;
    }

    public function canAbsorb(self $other): bool
    {
        return null === $this->mergeObstacleWith($other);
    }

    public function absorb(self $other, ChannelChargePolicy $charges): void
    {
        $obstacle = $this->mergeObstacleWith($other);
        if (null !== $obstacle) {
            throw new OrdersNotMergeable($obstacle);
        }

        $this->lineSet()->absorb($other->lines());
        $this->absorbSuppliesOf($other);
        foreach ($other->importedSales() as $sale) {
            $sale->joinOrder($this);
            $this->importedSales->add($sale);
        }
        $other->importedSales->clear();

        $this->appliedDiscounts = [...$this->appliedDiscounts, ...$other->appliedDiscounts];
        $this->shipping = $this->shipping->add($other->shipping);
        $this->placedAt = min($this->placedAt, $other->placedAt);
        $this->paymentMethod = PaymentMethod::combined($this->paymentMethod, $other->paymentMethod);
        $this->postage = $this->postage->add($other->postage);
        $this->chargeChannelCosts($charges);
    }

    private function absorbSuppliesOf(self $other): void
    {
        foreach ($other->supplies() as $supply) {
            $twin = $this->supplies->findFirst(static fn (int $key, OrderSupply $held): bool => $held->uses($supply->productId(), $supply->variant()));
            if (null === $twin) {
                $this->supplies->add($supply->copyInto($this));
                continue;
            }
            $twin->add($supply->quantity(), $supply->cost());
        }
    }

    public function chargeChannelCosts(ChannelChargePolicy $charges): void
    {
        $this->recordSales();
        $this->channelCharges = array_map(static fn (OrderCharge $charge): array => $charge->toArray(), $charges->chargesOn($this));
        $this->recordChannelCosts();
    }

    /**
     * @return list<OrderCharge>
     */
    public function channelCharges(): array
    {
        return array_map(OrderCharge::fromArray(...), $this->channelCharges);
    }

    public function stamp(Money $postage): void
    {
        if ($postage->isNegative()) {
            throw new NegativePostage();
        }

        $this->postage = $postage;
        $this->recordChannelCosts();
    }

    public function postage(): Money
    {
        return $this->postage;
    }

    public function channelCosts(): Money
    {
        return $this->channelCosts;
    }

    public function profit(): Money
    {
        return $this->total->subtract($this->costOfGoods)->subtract($this->suppliesCost)->subtract($this->channelCosts);
    }

    public function fillMissingCosts(Ulid $productId, ?string $variant, Money $unitCost): int
    {
        if ($unitCost->isZero()) {
            return 0;
        }
        $filled = 0;
        foreach ($this->lines as $line) {
            if ($line->hasUnknownCost() && $line->isFor($productId, $variant)) {
                $line->costAt($unitCost);
                ++$filled;
            }
        }
        $this->recordSales();

        return $filled;
    }

    /**
     * @param callable(int, Money): ?Money $newCost
     */
    public function recost(Ulid $productId, ?string $variant, callable $newCost): int
    {
        $this->assertOpen();
        $recosted = 0;
        foreach ($this->lines() as $line) {
            $recosted += (int) ($line->isFor($productId, $variant) && $line->recost($newCost));
        }
        foreach ($this->supplies() as $supply) {
            $recosted += (int) ($supply->uses($productId, $variant) && $supply->recost($newCost));
        }
        $this->recordSales();

        return $recosted;
    }

    public function unknownCostLines(): int
    {
        return \count(array_filter($this->lines(), static fn (OrderLine $line): bool => $line->hasUnknownCost()));
    }

    public function unidentifiedLines(): int
    {
        return \count(array_filter($this->lines(), static fn (OrderLine $line): bool => $line->sellsUnknownProduct()));
    }

    public function useSupply(SellableItem $supply, int $quantity, Money $cost): void
    {
        $this->assertOpen();
        $productId = $supply->productId;
        if (null === $productId) {
            throw new SupplyNotOnChannel($supply->label(), $this->reference);
        }

        $twin = $this->supplies->findFirst(static fn (int $key, OrderSupply $held): bool => $held->uses($productId, $supply->variant));
        if (null === $twin) {
            $this->supplies->add(new OrderSupply($this, $productId, $supply, $quantity, $cost));
        } else {
            $twin->add($quantity, $cost);
        }
        $this->recordSales();
    }

    public function returnSupply(Ulid $supplyLineId): OrderSupply
    {
        $this->assertOpen();
        $supply = $this->supplies->findFirst(static fn (int $key, OrderSupply $supply): bool => $supply->id()->equals($supplyLineId))
            ?? throw new NotFound('order_supply', (string) $supplyLineId);
        $this->supplies->removeElement($supply);
        $this->recordSales();

        return $supply;
    }

    /**
     * @return list<OrderSupply>
     */
    public function supplies(): array
    {
        return array_values($this->supplies->toArray());
    }

    public function suppliesCost(): Money
    {
        return $this->suppliesCost;
    }

    public function paymentMethod(): ?PaymentMethod
    {
        return $this->paymentMethod;
    }

    /**
     * @return list<OrderLine>
     */
    public function lines(): array
    {
        return $this->lineSet()->all();
    }

    public function raisePricesTo(Ulid $productId, ?string $variant, Money $unitPrice, string $discountLabel): void
    {
        $raised = Money::sum(array_map(static fn (OrderLine $line): Money => $line->raiseTo($unitPrice), $this->lineSet()->matching($productId, $variant)));
        if ($raised->isPositive()) {
            $this->appliedDiscounts = OrderDiscounts::withLabelled($this->appliedDiscounts, $discountLabel, $raised);
        }
        $this->recordSales();
    }

    public function moveSales(Ulid $productId, ?string $variant, SellableItem $to): void
    {
        $this->lineSet()->move($this->lineSet()->matching($productId, $variant), $to);
        if (null !== $to->productId) {
            $this->appliedDiscounts = array_map(static fn (AppliedDiscount $discount): AppliedDiscount => $discount->withSalesMoved($productId, $variant, $to->productId, $to->variant), $this->appliedDiscounts);
        }
        $this->recordSales();
    }

    /**
     * @param list<AppliedDiscount> $calculated
     */
    public function coverDiscounts(array $calculated): bool
    {
        $discounts = $this->appliedDiscounts;
        $covered = array_map(static fn (AppliedDiscount $discount): AppliedDiscount => $discount->coveredAs($calculated), $discounts);
        if ($covered == $discounts) {
            return false;
        }
        $this->appliedDiscounts = $covered;
        $this->recordSales();

        return true;
    }

    public function lineToIdentify(Ulid $lineId): OrderLine
    {
        $this->assertOpen();

        return $this->lineSet()->find($lineId);
    }

    public function identifyLine(Ulid $lineId, SellableItem $item, Money $cost): void
    {
        $this->lineToIdentify($lineId)->identify($item, $cost);
        $this->recordSales();
    }

    /**
     * @param list<OrderedItem>     $items
     * @param list<AppliedDiscount> $ruleDiscounts
     * @param list<Ulid>            $alongWith
     */
    public function splitLine(Ulid $lineId, array $items, array $ruleDiscounts, string $discountLabel, array $alongWith, ChannelChargePolicy $charges): void
    {
        $split = $this->linesToSplit($lineId, $alongWith);
        $gap = LineSplit::gap($split, $items);

        $this->lineSet()->replace($split, $items);
        if ($gap->isPositive()) {
            $this->appliedDiscounts = OrderDiscounts::withGap($this->appliedDiscounts, $gap, $ruleDiscounts, $discountLabel);
        }
        $this->chargeChannelCosts($charges);
    }

    /**
     * @param list<Ulid> $alongWith
     *
     * @return non-empty-list<OrderLine>
     */
    private function linesToSplit(Ulid $lineId, array $alongWith): array
    {
        $lines = [(string) $lineId => $this->lineToIdentify($lineId)];
        foreach ($alongWith as $otherId) {
            $lines[(string) $otherId] ??= $this->lineSet()->find($otherId);
        }

        return array_values($lines);
    }

    public function itemCount(): int
    {
        return array_sum($this->lines->map(static fn (OrderLine $line): int => $line->quantity())->toArray());
    }

    /**
     * @return list<AppliedDiscount>
     */
    public function appliedDiscounts(): array
    {
        return $this->appliedDiscounts;
    }

    /**
     * @param callable(\DateTimeImmutable): AppliedDiscount $grantOn
     */
    public function grantDiscount(callable $grantOn, ChannelChargePolicy $charges): void
    {
        $this->assertOpen();
        $granted = $grantOn($this->placedAt);
        $discounts = $this->appliedDiscounts();
        if (array_any($discounts, static fn (AppliedDiscount $discount): bool => $discount->isManual() && null !== $granted->ruleId && $granted->ruleId->equals($discount->ruleId))) {
            throw new DiscountAlreadyGranted($granted->label, $this->reference);
        }

        $this->settleDiscounts([...$discounts, $granted], $charges);
    }

    public function withdrawDiscount(Ulid $ruleId, ChannelChargePolicy $charges): void
    {
        $this->assertOpen();
        $discounts = $this->appliedDiscounts();
        $kept = array_values(array_filter($discounts, static fn (AppliedDiscount $discount): bool => !$discount->isManual() || !$ruleId->equals($discount->ruleId)));
        if (\count($kept) === \count($discounts)) {
            throw new NotFound('discount', (string) $ruleId);
        }

        $this->settleDiscounts($kept, $charges);
    }

    /**
     * @param list<AppliedDiscount> $discounts
     */
    private function settleDiscounts(array $discounts, ChannelChargePolicy $charges): void
    {
        $this->applyDiscounts(AppliedDiscount::settle($discounts, $this->linesTotal()));
        $this->chargeChannelCosts($charges);
    }

    private function fillWith(Basket $basket, ChannelChargePolicy $charges): void
    {
        $this->stock($basket->items);
        $this->applyDiscounts($basket->discounts);
        $this->chargeChannelCosts($charges);
    }

    /**
     * @param list<OrderedItem> $items
     */
    private function stock(array $items): void
    {
        if ([] === $items) {
            throw new EmptyOrder();
        }
        foreach ($items as $item) {
            $this->lineSet()->add($item);
        }
    }

    private function assertOpen(): void
    {
        if (OrderStatus::Open !== $this->status()) {
            throw new RefundedOrderLocked($this->reference);
        }
    }

    private function status(): OrderStatus
    {
        return match (true) {
            null === $this->refundedAt => OrderStatus::Open,
            $this->cancelled => OrderStatus::Cancelled,
            default => OrderStatus::Refunded,
        };
    }

    private function lineSet(): OrderLines
    {
        return new OrderLines($this, $this->lines);
    }

    /**
     * @param list<AppliedDiscount> $discounts
     */
    private function applyDiscounts(array $discounts): void
    {
        if (AppliedDiscount::total($discounts)->greaterThan($this->linesTotal())) {
            throw new DiscountExceedsSubtotal();
        }

        $this->appliedDiscounts = $discounts;
    }

    public function workspace(): Workspace
    {
        return $this->workspace;
    }

    private function linesTotal(): Money
    {
        return $this->lineSet()->total();
    }

    private function recordSales(): void
    {
        $lines = $this->lines();
        $figures = OrderFigures::of($lines, $this->supplies(), $this->appliedDiscounts(), $this->shipping);
        $this->subtotal = $figures->subtotal;
        $this->discountTotal = $figures->discountTotal;
        $this->total = $figures->total;
        $this->costOfGoods = $figures->costOfGoods;
        $this->suppliesCost = $figures->suppliesCost;
        foreach ($lines as $index => $line) {
            $line->shareDiscount($figures->shares[$index]);
        }
    }

    private function recordChannelCosts(): void
    {
        $this->channelCosts = Money::sum(array_map(static fn (OrderCharge $charge): Money => $charge->amount, $this->channelCharges()))->add($this->postage);
    }

    private function mergeObstacleWith(self $other): ?string
    {
        return match (true) {
            $other === $this => 'same_order',
            $this->isRefunded() || $other->isRefunded() => 'refunded',
            !($this->eventId?->equals($other->eventId) ?? null === $other->eventId) => 'different_event',
            $other->source !== $this->source => 'different_source',
            default => null,
        };
    }
}
