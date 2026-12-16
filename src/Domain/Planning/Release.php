<?php

declare(strict_types=1);

namespace App\Domain\Planning;

use App\Domain\Identity\Workspace;
use App\Domain\Planning\Exception\UnknownStep;
use App\Domain\Shared\BusinessTime;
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

    #[ORM\Column(type: UlidType::NAME, unique: true, nullable: true)]
    private ?Ulid $collectionId;

    #[ORM\Column(type: UlidType::NAME, unique: true, nullable: true)]
    private ?Ulid $designId;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $day = null;

    #[ORM\Column(type: UlidType::NAME, nullable: true)]
    private ?Ulid $eventId = null;

    /** @var list<array{label: string, days: int|float, perDesign: bool, waiting: bool, done: bool}> */
    #[ORM\Column(type: Types::JSON)]
    private array $steps = [];

    /**
     * @param list<array{label: string, days: int|float, perDesign?: bool, waiting?: bool, done?: bool}> $steps
     */
    private function __construct(Workspace $workspace, ?Ulid $collectionId, ?Ulid $designId, ?\DateTimeImmutable $day, ?Ulid $eventId, array $steps)
    {
        $this->id = new Ulid();
        $this->workspace = $workspace;
        $this->collectionId = $collectionId;
        $this->designId = $designId;
        $this->schedule($day, $eventId);
        $this->replan($steps);
    }

    /**
     * @param list<array{label: string, days: int|float, perDesign?: bool, waiting?: bool, done?: bool}> $steps
     */
    public static function ofCollection(Workspace $workspace, Ulid $collectionId, ?\DateTimeImmutable $day, ?Ulid $eventId, array $steps): self
    {
        return new self($workspace, $collectionId, null, $day, $eventId, $steps);
    }

    /**
     * @param list<array{label: string, days: int|float, perDesign?: bool, waiting?: bool, done?: bool}> $steps
     */
    public static function ofDesign(Workspace $workspace, Ulid $designId, ?\DateTimeImmutable $day, ?Ulid $eventId, array $steps): self
    {
        return new self($workspace, null, $designId, $day, $eventId, $steps);
    }

    public function schedule(?\DateTimeImmutable $day, ?Ulid $eventId): void
    {
        $this->day = TargetDay::chosen($day, $eventId);
        $this->eventId = $eventId;
    }

    /**
     * @param list<array{label: string, days: int|float, perDesign?: bool, waiting?: bool, done?: bool}> $steps
     */
    public function replan(array $steps): void
    {
        $this->steps = StepList::clean($steps);
    }

    public function tick(string $label, bool $done): void
    {
        $index = array_search($label, array_column($this->steps, 'label'), true);
        if (false === $index) {
            throw new UnknownStep($label);
        }

        $this->steps[$index]['done'] = $done;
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
        return $this->collectionId;
    }

    public function designId(): ?Ulid
    {
        return $this->designId;
    }

    public function day(): ?\DateTimeImmutable
    {
        return $this->day;
    }

    public function eventId(): ?Ulid
    {
        return $this->eventId;
    }

    public function releaseDay(?EventDays $days): \DateTimeImmutable
    {
        return TargetDay::of($this->day, $days);
    }

    public function isPastOn(\DateTimeImmutable $today, ?EventDays $days): bool
    {
        return BusinessTime::day($this->releaseDay($days)) < BusinessTime::day($today);
    }

    /**
     * @return list<array{label: string, days: int|float, perDesign: bool, waiting: bool, done: bool}>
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
