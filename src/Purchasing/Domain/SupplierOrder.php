<?php

declare(strict_types=1);

namespace App\Purchasing\Domain;

use App\Identity\Domain\Workspace;
use App\Purchasing\Domain\Exception\EmptySupplierOrder;
use App\Purchasing\Domain\Exception\ReceivedQuantityMissing;
use App\Purchasing\Domain\Exception\SupplierOrderAlreadyReceived;
use App\Purchasing\Domain\Exception\SupplierOrderNotReceived;
use App\Purchasing\Domain\Exception\SupplierReferenceTooLong;
use App\Reference\Domain\Referenced;
use App\Reference\Domain\ReferenceSubject;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Domain\ItemKey;
use App\Shared\Domain\Money;
use App\Shared\Domain\OptionalText;
use App\Shared\Domain\Reference;
use App\Shared\Domain\SellableItem;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'supplier_order')]
#[ORM\UniqueConstraint(name: 'supplier_order_workspace_reference', columns: ['workspace_id', 'reference'])]
class SupplierOrder implements Referenced
{
    public const int SUPPLIER_REFERENCE_MAX_LENGTH = 100;

    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\Column(length: 64)]
    private string $reference;

    #[ORM\Column(length: self::SUPPLIER_REFERENCE_MAX_LENGTH, nullable: true)]
    private ?string $supplierReference = null;

    #[ORM\ManyToOne(targetEntity: Supplier::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Supplier $supplier;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $orderedOn;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'discount_')]
    private Money $discount;

    #[ORM\Embedded(class: Money::class, columnPrefix: 'delivery_fees_')]
    private Money $deliveryFees;

    #[ORM\Embedded(class: ExchangeRate::class, columnPrefix: false)]
    private ExchangeRate $exchangeRate;

    #[ORM\Column(length: 16, enumType: SupplierOrderStatus::class)]
    private SupplierOrderStatus $status = SupplierOrderStatus::Ordered;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $receivedAt = null;

    /** @var Collection<int, SupplierOrderLine> */
    #[ORM\OneToMany(targetEntity: SupplierOrderLine::class, mappedBy: 'order', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => \SortDirection::Ascending, 'id' => \SortDirection::Ascending])]
    private Collection $lines;

    /**
     * @param list<PurchasedItem> $items
     */
    private function __construct(string $reference, Supplier $supplier, \DateTimeImmutable $orderedOn, array $items, Money $discount, Money $deliveryFees)
    {
        $this->id = new Ulid();
        $this->workspace = $supplier->workspace();
        $this->changeReference(Reference::of($reference));
        $this->lines = new ArrayCollection();
        $this->exchangeRate = ExchangeRate::euro();
        $this->revise($supplier, $orderedOn, $items, $discount, $deliveryFees);
    }

    /**
     * @param list<PurchasedItem> $items
     */
    public static function place(string $reference, Supplier $supplier, \DateTimeImmutable $orderedOn, array $items, ?Money $discount = null, ?Money $deliveryFees = null): self
    {
        return new self($reference, $supplier, $orderedOn, $items, $discount ?? Money::zero(), $deliveryFees ?? Money::zero());
    }

    /**
     * @param list<PurchasedItem> $items
     */
    public function revise(Supplier $supplier, \DateTimeImmutable $orderedOn, array $items, ?Money $discount = null, ?Money $deliveryFees = null): void
    {
        if ([] === $items) {
            throw new EmptySupplierOrder();
        }
        $discount ??= Money::zero();
        $deliveryFees ??= Money::zero();
        if ($discount->isNegative()) {
            throw new NegativeAmount('overall_discount');
        }
        if ($deliveryFees->isNegative()) {
            throw new NegativeAmount('delivery_cost');
        }

        $this->supplier = $supplier;
        $this->orderedOn = $orderedOn;
        $this->book()->replace($this, $items);
        $this->allocate($discount, $deliveryFees);
    }

    public function absorb(self $other): void
    {
        $merge = new SupplierOrderMerge($this, $other);
        $merge->assertPossible();

        foreach ($other->lines() as $line) {
            $this->book()->absorb($this, $line);
        }
        $this->orderedOn = $merge->orderedOn();
        $this->receivedAt = $merge->receivedAt();
        $this->supplierReference = $merge->joinSupplierReference();
        $this->allocate($merge->discount(), $merge->deliveryFees());
    }

    public function moveItem(ItemKey $from, SellableItem $to): void
    {
        $this->book()->move($from, $to);
        $this->allocate($this->discount, $this->deliveryFees);
    }

    public function redateReception(\DateTimeImmutable $receivedAt): void
    {
        if (!$this->isReceived()) {
            throw new SupplierOrderNotReceived($this->reference);
        }

        $this->receivedAt = $receivedAt;
    }

    public function isReceived(): bool
    {
        return SupplierOrderStatus::Received === $this->status;
    }

    public function priceIn(ExchangeRate $exchangeRate): void
    {
        $this->exchangeRate = $exchangeRate;
    }

    public function inEuros(Money $amount): Money
    {
        return $this->exchangeRate->inEuros($amount);
    }

    public function exchangeRate(): ExchangeRate
    {
        return $this->exchangeRate;
    }

    public function referToSupplierOrder(?string $supplierReference): void
    {
        $supplierReference = OptionalText::of($supplierReference);
        if (null !== $supplierReference && mb_strlen($supplierReference) > self::SUPPLIER_REFERENCE_MAX_LENGTH) {
            throw new SupplierReferenceTooLong(self::SUPPLIER_REFERENCE_MAX_LENGTH);
        }

        $this->supplierReference = $supplierReference;
    }

    private function allocate(Money $discount, Money $deliveryFees): void
    {
        $this->book()->allocate($discount, $deliveryFees);
        $this->discount = $discount;
        $this->deliveryFees = $deliveryFees;
    }

    private function book(): SupplierOrderLines
    {
        return new SupplierOrderLines($this->lines);
    }

    /**
     * @param array<string, int> $receivedQuantities
     *
     * @return list<SupplierOrderLine>
     */
    public function receive(array $receivedQuantities, \DateTimeImmutable $receivedAt): array
    {
        if ($this->isReceived()) {
            throw new SupplierOrderAlreadyReceived($this->reference);
        }

        foreach ($this->lines() as $line) {
            $quantity = $receivedQuantities[(string) $line->id()] ?? throw new ReceivedQuantityMissing($line->label());
            $line->receive($quantity);
        }
        $this->status = SupplierOrderStatus::Received;
        $this->receivedAt = $receivedAt;

        return array_values(array_filter($this->lines(), static fn (SupplierOrderLine $line): bool => $line->receivedQuantity() > 0));
    }

    public function subtotal(): Money
    {
        return $this->book()->subtotal();
    }

    public function orderedUnits(): int
    {
        return $this->book()->orderedUnits();
    }

    public function receivedUnits(): int
    {
        return $this->book()->receivedUnits();
    }

    public function total(): Money
    {
        return $this->subtotal()->subtract($this->discount)->add($this->deliveryFees);
    }

    public function discount(): Money
    {
        return $this->discount;
    }

    public function deliveryFees(): Money
    {
        return $this->deliveryFees;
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
        return ReferenceSubject::at(BusinessTime::midnightOfDate($this->orderedOn));
    }

    public function changeReference(Reference $reference): void
    {
        $this->reference = $reference->value;
    }

    public function supplierReference(): ?string
    {
        return $this->supplierReference;
    }

    public function supplier(): Supplier
    {
        return $this->supplier;
    }

    public function orderedOn(): \DateTimeImmutable
    {
        return $this->orderedOn;
    }

    public function status(): SupplierOrderStatus
    {
        return $this->status;
    }

    public function receivedAt(): ?\DateTimeImmutable
    {
        return $this->receivedAt;
    }

    /**
     * @return list<SupplierOrderLine>
     */
    public function lines(): array
    {
        return $this->book()->sorted();
    }

    public function workspace(): Workspace
    {
        return $this->workspace;
    }
}
