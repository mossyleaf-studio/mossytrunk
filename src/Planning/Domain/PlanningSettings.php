<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use App\Identity\Domain\Workspace;
use App\Planning\Domain\Exception\UnknownRestDay;
use App\Shared\Domain\ReadyMargin;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'planning_settings')]
class PlanningSettings
{
    public const int DEFAULT_READY_DAYS_BEFORE = 3;
    public const int DEFAULT_REST_DAY = 1;

    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(unique: true, nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    /** @var list<PlannedStep> */
    #[ORM\Column(type: 'step_template')]
    private array $steps = [];

    #[ORM\Column(options: ['default' => self::DEFAULT_READY_DAYS_BEFORE])]
    private int $readyDaysBefore = self::DEFAULT_READY_DAYS_BEFORE;

    #[ORM\Column(nullable: true, options: ['default' => self::DEFAULT_REST_DAY])]
    private ?int $restDay = self::DEFAULT_REST_DAY;

    #[ORM\Column(options: ['default' => CommissionEffort::DEFAULT_MARGIN])]
    private int $commissionMargin = CommissionEffort::DEFAULT_MARGIN;

    private function __construct(Workspace $workspace)
    {
        $this->id = new Ulid();
        $this->workspace = $workspace;
    }

    public static function of(Workspace $workspace): self
    {
        return new self($workspace);
    }

    /**
     * @param list<PlannedStep> $steps
     */
    public function define(array $steps, int $readyDaysBefore, ?int $restDay, int $commissionMargin = CommissionEffort::DEFAULT_MARGIN): void
    {
        $this->steps = array_map(static fn (PlannedStep $step): PlannedStep => $step->withDone(false), StepList::clean($steps));
        $this->readyDaysBefore = ReadyMargin::days($readyDaysBefore);
        $this->restDay = null === $restDay || ($restDay >= 1 && $restDay <= 7) ? $restDay : throw new UnknownRestDay($restDay);
        $this->commissionMargin = CommissionEffort::margin($commissionMargin);
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function workspace(): Workspace
    {
        return $this->workspace;
    }

    /**
     * @return list<PlannedStep>
     */
    public function steps(): array
    {
        return $this->steps;
    }

    public function readyDaysBefore(): int
    {
        return $this->readyDaysBefore;
    }

    public function restDay(): ?int
    {
        return $this->restDay;
    }

    public function commissionMargin(): int
    {
        return $this->commissionMargin;
    }
}
