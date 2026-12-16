<?php

declare(strict_types=1);

namespace App\Domain\Planning;

use App\Domain\Identity\Workspace;
use App\Domain\Planning\Exception\RestockFromAnotherSupplier;
use App\Domain\Purchasing\LeadTime;
use App\Domain\Shared\BusinessTime;
use App\Domain\Shared\OptionalText;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'restock')]
class Restock
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\Column(type: UlidType::NAME)]
    private Ulid $supplierId;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $note = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $day = null;

    #[ORM\Column(type: UlidType::NAME, nullable: true)]
    private ?Ulid $eventId = null;

    #[ORM\Column]
    private int $leadDays;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $orderedOn = null;

    #[ORM\Column(type: UlidType::NAME, nullable: true)]
    private ?Ulid $supplierOrderId = null;

    private function __construct(Workspace $workspace, Ulid $supplierId, ?string $note, Ulid $eventId, int $leadDays)
    {
        $this->id = new Ulid();
        $this->workspace = $workspace;
        $this->apply($supplierId, $note, $eventId, $leadDays);
    }

    public static function plan(Workspace $workspace, Ulid $supplierId, ?string $note, Ulid $eventId, int $leadDays): self
    {
        return new self($workspace, $supplierId, $note, $eventId, $leadDays);
    }

    public function revise(Ulid $supplierId, ?string $note, Ulid $eventId, int $leadDays, string $currentSupplierName): void
    {
        if (null !== $this->supplierOrderId && !$this->supplierId->equals($supplierId)) {
            throw new RestockFromAnotherSupplier($currentSupplierName);
        }

        $this->apply($supplierId, $note, $eventId, $leadDays);
    }

    public function markOrdered(\DateTimeImmutable $on): void
    {
        $this->orderedOn = BusinessTime::midnightOf($on);
        $this->supplierOrderId = null;
    }

    public function orderedThrough(PlacedOrder $order, string $supplierName): void
    {
        if (!$order->supplierId->equals($this->supplierId)) {
            throw new RestockFromAnotherSupplier($supplierName);
        }

        $this->supplierOrderId = $order->id;
        $this->orderedOn = $order->orderedOn;
    }

    public function followOrder(PlacedOrder $order): void
    {
        if (null === $this->supplierOrderId || !$this->supplierOrderId->equals($order->id)) {
            return;
        }

        $this->orderedOn = $order->orderedOn;
        if (!$order->supplierId->equals($this->supplierId)) {
            $this->supplierOrderId = null;
        }
    }

    public function markNotOrdered(): void
    {
        $this->orderedOn = null;
        $this->supplierOrderId = null;
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function workspace(): Workspace
    {
        return $this->workspace;
    }

    public function supplierId(): Ulid
    {
        return $this->supplierId;
    }

    public function note(): ?string
    {
        return $this->note;
    }

    public function day(): ?\DateTimeImmutable
    {
        return $this->day;
    }

    public function eventId(): ?Ulid
    {
        return $this->eventId;
    }

    public function leadDays(): int
    {
        return $this->leadDays;
    }

    public function orderedOn(): ?\DateTimeImmutable
    {
        return $this->orderedOn;
    }

    public function supplierOrderId(): ?Ulid
    {
        return $this->supplierOrderId;
    }

    public function isOrdered(): bool
    {
        return null !== $this->orderedOn;
    }

    public function targetDay(?EventDays $days): \DateTimeImmutable
    {
        return TargetDay::of($this->day, $days);
    }

    public function readyBy(?EventDays $days): \DateTimeImmutable
    {
        return $days->readyBy ?? $this->targetDay($days);
    }

    public function orderBy(?EventDays $days): \DateTimeImmutable
    {
        return $this->readyBy($days)->modify(\sprintf('-%d days', $this->leadDays));
    }

    public function isPastOn(\DateTimeImmutable $today, ?EventDays $days): bool
    {
        return BusinessTime::day($this->targetDay($days)) < BusinessTime::day($today);
    }

    public function stateOn(\DateTimeImmutable $today, ?EventDays $days): StepState
    {
        return match (true) {
            $this->isOrdered() => StepState::Done,
            BusinessTime::day($this->orderBy($days)) < BusinessTime::day($today) => StepState::Late,
            default => StepState::Upcoming,
        };
    }

    private function apply(Ulid $supplierId, ?string $note, Ulid $eventId, int $leadDays): void
    {
        $this->day = null;
        $this->eventId = $eventId;
        $this->leadDays = LeadTime::days($leadDays);
        $this->supplierId = $supplierId;
        $this->note = OptionalText::of($note);
    }
}
