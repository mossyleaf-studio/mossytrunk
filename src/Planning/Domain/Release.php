<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use App\Identity\Domain\Workspace;
use App\Planning\Domain\Exception\UnknownStep;
use App\Shared\Domain\BusinessTime;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'release_plan')]
class Release
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\Embedded(class: ReleaseSubject::class, columnPrefix: false)]
    private ReleaseSubject $subject;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $day = null;

    #[ORM\Column(type: UlidType::NAME, nullable: true)]
    private ?Ulid $eventId = null;

    /** @var list<PlannedStep> */
    #[ORM\Column(type: 'release_steps')]
    private array $steps = [];

    /**
     * @param list<PlannedStep> $steps
     */
    private function __construct(Workspace $workspace, ReleaseSubject $subject, ?\DateTimeImmutable $day, ?Ulid $eventId, array $steps)
    {
        $this->id = new Ulid();
        $this->workspace = $workspace;
        $this->subject = $subject;
        $this->schedule($day, $eventId);
        $this->replan($steps);
    }

    /**
     * @param list<PlannedStep> $steps
     */
    public static function ofCollection(Workspace $workspace, Ulid $collectionId, ?\DateTimeImmutable $day, ?Ulid $eventId, array $steps): self
    {
        return new self($workspace, ReleaseSubject::collection($collectionId), $day, $eventId, $steps);
    }

    /**
     * @param list<PlannedStep> $steps
     */
    public static function ofDesign(Workspace $workspace, Ulid $designId, ?\DateTimeImmutable $day, ?Ulid $eventId, array $steps): self
    {
        return new self($workspace, ReleaseSubject::design($designId), $day, $eventId, $steps);
    }

    public function schedule(?\DateTimeImmutable $day, ?Ulid $eventId): void
    {
        $day = TargetDay::chosen($day, $eventId);
        if ($day?->format('Y-m-d') !== $this->day?->format('Y-m-d') || (string) $eventId !== (string) $this->eventId) {
            $this->steps = array_map(static fn (PlannedStep $step): PlannedStep => $step->withDone(false)->withDone($step->done), $this->steps);
        }
        $this->day = $day;
        $this->eventId = $eventId;
    }

    /**
     * @param list<PlannedStep> $steps
     */
    public function replan(array $steps): void
    {
        $steps = StepList::clean($steps);
        $kept = array_column($this->steps, null, 'label');
        $template = static fn (PlannedStep $step): array => $step->template();
        $unchanged = array_map($template, $this->steps) === array_map($template, $steps);
        $this->steps = array_map(static fn (PlannedStep $step): PlannedStep => self::carrying($step, $kept[$step->label] ?? null, $unchanged), $steps);
    }

    public function hasStep(string $label): bool
    {
        return \in_array($label, array_column($this->steps, 'label'), true);
    }

    public function tick(string $label, bool $done): void
    {
        if (!$this->hasStep($label)) {
            throw new UnknownStep($label);
        }

        $this->steps = array_map(static fn (PlannedStep $step): PlannedStep => $step->label === $label ? $step->withDone($done) : $step, $this->steps);
    }

    /**
     * @param list<PlannedStep> $steps the release's own steps, held on other days
     */
    public function hold(array $steps): void
    {
        $this->steps = $steps;
    }

    /**
     * @param array<string, array{string, string}> $dates start and end day of each step, by label
     *
     * @return list<PlannedStep> the steps, each finished one keeping the days it has
     */
    public function stepsKeeping(array $dates): array
    {
        return array_map(static fn (PlannedStep $step): PlannedStep => isset($dates[$step->label]) ? $step->pinned(...$dates[$step->label]) : $step, $this->steps);
    }

    /**
     * @param list<ScheduledStep> $placed
     */
    public function place(array $placed, \DateTimeImmutable $lastDay): void
    {
        $byLabel = array_column($placed, null, 'label');
        $this->steps = array_map(static function (PlannedStep $step) use ($byLabel, $lastDay): PlannedStep {
            $on = $byLabel[$step->label] ?? null;

            return null === $on ? $step : $step->placed(BusinessTime::day($on->start), BusinessTime::day($on->end), BusinessTime::day($lastDay), StepDuration::halves($on->duration));
        }, $this->steps);
    }

    private static function carrying(PlannedStep $step, ?PlannedStep $before, bool $unchanged): PlannedStep
    {
        if (null === $before?->pinnedEnd) {
            return $step;
        }
        if (null !== $before->placedFor && !$step->done) {
            return $unchanged ? $before : $step;
        }

        return $step->held($step->done ? $before->pinnedStart : null, $before->pinnedEnd);
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function workspace(): Workspace
    {
        return $this->workspace;
    }

    public function collectionId(): ?Ulid
    {
        return $this->subject->collectionId();
    }

    public function designId(): ?Ulid
    {
        return $this->subject->designId();
    }

    public function day(): ?\DateTimeImmutable
    {
        return $this->day;
    }

    public function eventId(): ?Ulid
    {
        return $this->eventId;
    }

    public function releaseDayOn(EventDays $days): \DateTimeImmutable
    {
        return BusinessTime::midnightOfDate($this->day ?? $days->start);
    }

    public function releaseDay(?EventDays $days): \DateTimeImmutable
    {
        return null === $days ? BusinessTime::midnightOfDate($this->day ?? throw new \LogicException('A release on an event needs the days of its event.')) : $this->releaseDayOn($days);
    }

    public function isPastOn(\DateTimeImmutable $today, ?EventDays $days): bool
    {
        return BusinessTime::day($this->releaseDay($days)) < BusinessTime::day($today);
    }

    /**
     * @return list<PlannedStep>
     */
    public function steps(): array
    {
        return $this->steps;
    }

    /**
     * @return list<ScheduledStep>
     */
    public function scheduledSteps(?EventDays $days, int $designs, ?int $restDay, TakenDays $taken = new TakenDays()): array
    {
        return ReleaseSchedule::endingOn($days->readyBy ?? $this->releaseDay($days)->modify('-1 day'), $this->steps, $designs, $restDay, $taken);
    }
}
