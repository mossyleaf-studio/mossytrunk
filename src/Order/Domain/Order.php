<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Identity\Domain\Workspace;
use App\Order\Domain\Exception\OrderOutsideEvent;
use App\Order\Domain\Exception\RefundedOrderLocked;
use App\Reference\Domain\Referenced;
use App\Reference\Domain\ReferenceSubject;
use App\Shared\Domain\AppliedDiscount;
use App\Shared\Domain\ChannelRate;
use App\Shared\Domain\CostLabel;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Shared\Domain\OptionalText;
use App\Shared\Domain\Reference;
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
    #[ORM\OneToMany(targetEntity: OrderLine::class, mappedBy: 'order', cascade: ['persist', 'refresh'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => \SortDirection::Ascending])]
    private Collection $lines;

    /** @var Collection<int, OrderSupply> */
    #[ORM\OneToMany(targetEntity: OrderSupply::class, mappedBy: 'order', cascade: ['persist', 'refresh'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => \SortDirection::Ascending])]
    private Collection $supplies;

    #[ORM\Column(length: 32)]
    private string $source;

    /** @var Collection<int, ImportedSale> */
    #[ORM\OneToMany(targetEntity: ImportedSale::class, mappedBy: 'order', cascade: ['persist', 'refresh'])]
    #[ORM\OrderBy(['id' => \SortDirection::Ascending])]
    private Collection $importedSales;

    #[ORM\Column(length: 16, nullable: true, enumType: PaymentMethod::class)]
    private ?PaymentMethod $paymentMethod = null;

    #[ORM\Embedded(class: OrderLifecycle::class, columnPrefix: false)]
    private OrderLifecycle $lifecycle;

    #[ORM\Embedded(class: OrderBilling::class, columnPrefix: false)]
    private OrderBilling $billing;

    #[ORM\Embedded(class: OrderDiscountLedger::class, columnPrefix: false)]
    private OrderDiscountLedger $discountLedger;

    #[ORM\Embedded(class: RecordedFigures::class, columnPrefix: false)]
    private RecordedFigures $figures;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    /**
     * @param list<ChannelRate> $channelRates
     */
    private function __construct(string $reference, Workspace $workspace, ?EventReference $event, \DateTimeImmutable $placedAt, string $source, ?Ulid $channelId, array $channelRates)
    {
        if (null !== $event && !$event->covers($placedAt)) {
            throw new OrderOutsideEvent($event->name, $placedAt);
        }

        $this->id = new Ulid();
        $this->changeReference(Reference::of($reference));
        $this->eventId = $event?->id;
        $this->channelId = $channelId;
        $this->billing = OrderBilling::opened($channelRates);
        $this->lifecycle = new OrderLifecycle();
        $this->discountLedger = new OrderDiscountLedger();
        $this->workspace = $workspace;
        $this->placedAt = $placedAt;
        $this->source = $source;
        $this->lines = new ArrayCollection();
        $this->supplies = new ArrayCollection();
        $this->importedSales = new ArrayCollection();
    }

    /**
     * @param list<ChannelRate> $rates
     */
    public static function place(string $reference, Workspace $workspace, EventReference $event, \DateTimeImmutable $placedAt, Basket $basket, ?Ulid $channelId, array $rates): self
    {
        $order = new self($reference, $workspace, $event, $placedAt, self::MANUAL, $channelId, $rates);
        $order->lineSet()->stock($basket->items);
        $order->discounts()->apply($basket->discounts);

        return $order;
    }

    /**
     * @param list<ChannelRate> $rates
     */
    public static function placeOn(string $reference, Ulid $channelId, Workspace $workspace, \DateTimeImmutable $placedAt, Basket $basket, array $rates): self
    {
        $order = new self($reference, $workspace, null, $placedAt, self::MANUAL, $channelId, $rates);
        $order->lineSet()->stock($basket->items);
        $order->discounts()->apply($basket->discounts);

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
     * @param list<ChannelRate> $rates
     */
    public static function imported(string $reference, Workspace $workspace, ?EventReference $event, ?Ulid $channelId, array $items, ImportedReceipt $receipt, array $rates): self
    {
        $order = new self($reference, $workspace, $event, $receipt->placedAt, $receipt->source, $channelId, $rates);
        $order->billing = $order->billing->imported($receipt->shipping, $receipt->feeLabel->value);
        $order->lineSet()->stock($items);
        $order->importedSet()->add($receipt);
        $order->paymentMethod = $receipt->paymentMethod;
        $gap = $order->lineSet()->total()->subtract($receipt->charged);
        $order->discounts()->apply($gap->isZero() ? [] : OrderDiscounts::explaining($gap, $receipt->ruleDiscounts, $receipt->discountLabel));

        return $order;
    }

    public function figures(): RecordedFigures
    {
        return $this->figures;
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

    public function changeReference(Reference $reference): void
    {
        $this->reference = $reference->value;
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

    public function refund(\DateTimeImmutable $refundedAt): void
    {
        $this->lifecycle->refund($refundedAt, Reference::of($this->reference));
    }

    public function cancel(\DateTimeImmutable $cancelledAt): void
    {
        $this->lifecycle->cancel($cancelledAt, Reference::of($this->reference));
    }

    /**
     * @return list<AppliedDiscount>
     */
    public function appliedDiscounts(): array
    {
        return $this->discountLedger->all();
    }

    public function discounts(): OrderDiscountDesk
    {
        return new OrderDiscountDesk($this, $this->discountLedger);
    }

    public function lifecycle(): OrderLifecycle
    {
        return $this->lifecycle;
    }

    public function billing(): OrderBilling
    {
        return $this->billing;
    }

    public function settleSaleFee(string $source, string $externalId, Money $fee, CostLabel $feeLabel): void
    {
        $this->importedSet()->settleFee($source, $externalId, $fee);
        $this->billing = $this->billing->labelled($feeLabel->value);
        $this->recordFigures();
    }

    /**
     * @param list<ChannelRate> $rates
     */
    public function takeIn(self $other, array $rates): void
    {
        $this->requireOpen();
        $other->requireOpen();
        $this->lineSet()->absorb($other->lines());
        $this->supplySet()->absorb($other->supplySet()->items());
        $this->importedSet()->absorb($other->importedSet());

        $this->discountLedger->replace($this->discountLedger->book()->merged($other->discountLedger->book()));
        $this->placedAt = min($this->placedAt, $other->placedAt);
        $this->paymentMethod = PaymentMethod::combined($this->paymentMethod, $other->paymentMethod);
        $this->billing = $this->billing->combined($other->billing, $rates);
        $this->recordFigures();
    }

    public function recomputeCharges(ChannelChargePolicy $charges): void
    {
        $this->billing = $this->billing->chargedAt($charges->chargesOn($this));
        $this->recordFigures();
    }

    public function stamp(Money $postage): void
    {
        $this->billing = $this->billing->stamped($postage);
        $this->recordFigures();
    }

    /**
     * @param callable(int, Money): ?Money $newCost
     */
    public function recost(ItemKey $key, callable $newCost): int
    {
        $this->requireOpen();
        $recosted = $this->lineSet()->recost($key, $newCost) + $this->supplySet()->recost($key, $newCost);
        $this->recordFigures();

        return $recosted;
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

    public function requireOpen(): void
    {
        if ($this->lifecycle->isRefunded()) {
            throw new RefundedOrderLocked($this->reference);
        }
    }

    public function importedSet(): ImportedSales
    {
        return new ImportedSales($this, $this->importedSales);
    }

    public function lineSet(): OrderLines
    {
        return new OrderLines($this, $this->lines);
    }

    public function supplySet(): OrderSupplies
    {
        return new OrderSupplies($this, $this->supplies);
    }

    public function workspace(): Workspace
    {
        return $this->workspace;
    }

    public function recordFigures(): void
    {
        $this->discountLedger->sharedOnto($this->lines());
        $this->figures = RecordedFigures::of($this->lines(), $this->supplySet()->items(), $this->discountLedger->all(), $this->billing->shipping(), $this->billing->on($this->importedSet()->fees()));
    }
}
