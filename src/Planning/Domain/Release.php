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
        $this->day = TargetDay::chosen($day, $eventId);
        $this->eventId = $eventId;
    }

    /**
     * @param list<PlannedStep> $steps
     */
    public function replan(array $steps): void
    {
        $this->steps = StepList::clean($steps);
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
    public function scheduledSteps(?EventDays $days, int $designs, ?int $restDay): array
    {
        return ReleaseSchedule::endingOn($days->readyBy ?? $this->releaseDay($days)->modify('-1 day'), $this->steps, $designs, $restDay);
    }
}
