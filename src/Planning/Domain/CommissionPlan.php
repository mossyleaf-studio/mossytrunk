<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use App\Identity\Domain\Workspace;
use App\Shared\Domain\BusinessTime;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'commission_plan')]
class CommissionPlan
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $commissionId;

    #[ORM\Column]
    private int $estimateHalves;

    #[ORM\Column]
    private int $marginPercent;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $startDay;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $deliveryDay = null;

    /** @var array<string, int>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $workedDays = null;

    private function __construct(Workspace $workspace, Ulid $commissionId)
    {
        $this->id = new Ulid();
        $this->workspace = $workspace;
        $this->commissionId = $commissionId;
    }

    public static function of(Workspace $workspace, Ulid $commissionId, int|float $days, int $marginPercent, \DateTimeImmutable $startDay, ?\DateTimeImmutable $deliveryDay): self
    {
        $plan = new self($workspace, $commissionId);
        $plan->plan($days, $marginPercent, $startDay, $deliveryDay);

        return $plan;
    }

    public function plan(int|float $days, int $marginPercent, \DateTimeImmutable $startDay, ?\DateTimeImmutable $deliveryDay): void
    {
        $this->estimateHalves = CommissionEffort::halves($days);
        $this->marginPercent = CommissionEffort::margin($marginPercent);
        $this->startDay = BusinessTime::midnightOfDate($startDay);
        $this->deliveryDay = null === $deliveryDay ? null : BusinessTime::midnightOfDate($deliveryDay);
        $this->workedDays = null;
    }

    /**
     * @param array<string, int> $days the half days of the work, by day
     */
    public function finish(array $days, \DateTimeImmutable $today): void
    {
        $last = BusinessTime::day($today);
        $this->workedDays = array_filter($days, static fn (string $day): bool => $day <= $last, \ARRAY_FILTER_USE_KEY);
    }

    public function reopen(): void
    {
        $this->workedDays = null;
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function workspace(): Workspace
    {
        return $this->workspace;
    }

    public function commissionId(): Ulid
    {
        return $this->commissionId;
    }

    public function days(): int|float
    {
        return $this->estimateHalves / 2;
    }

    public function marginPercent(): int
    {
        return $this->marginPercent;
    }

    public function plannedHalves(): int
    {
        return CommissionEffort::plannedHalves($this->estimateHalves, $this->marginPercent);
    }

    public function plannedDays(): int|float
    {
        return $this->plannedHalves() / 2;
    }

    public function startDay(): \DateTimeImmutable
    {
        return $this->startDay;
    }

    public function deliveryDay(): ?\DateTimeImmutable
    {
        return $this->deliveryDay;
    }

    public function isDone(): bool
    {
        return null !== $this->workedDays;
    }

    /**
     * @return array<string, int>|null
     */
    public function workedDays(): ?array
    {
        return $this->workedDays;
    }
}
