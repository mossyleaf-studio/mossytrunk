<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use App\Identity\Domain\Workspace;
use App\Planning\Domain\Exception\UnknownRestDay;
use App\Shared\Domain\ReadyMargin;
use Doctrine\DBAL\Types\Types;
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

    /** @var list<array{label: string, days: int|float, perDesign: bool, waiting: bool}> */
    #[ORM\Column(type: Types::JSON)]
    private array $steps = [];

    #[ORM\Column(options: ['default' => self::DEFAULT_READY_DAYS_BEFORE])]
    private int $readyDaysBefore = self::DEFAULT_READY_DAYS_BEFORE;

    #[ORM\Column(nullable: true, options: ['default' => self::DEFAULT_REST_DAY])]
    private ?int $restDay = self::DEFAULT_REST_DAY;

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
     * @param list<array{label: string, days: int|float, perDesign?: bool, waiting?: bool}> $steps
     */
    public function define(array $steps, int $readyDaysBefore, ?int $restDay): void
    {
        $this->steps = array_map(static fn (array $step): array => ['label' => $step['label'], 'days' => $step['days'], 'perDesign' => $step['perDesign'], 'waiting' => $step['waiting']], StepList::clean($steps));
        $this->readyDaysBefore = ReadyMargin::days($readyDaysBefore);
        $this->restDay = null === $restDay || ($restDay >= 1 && $restDay <= 7) ? $restDay : throw new UnknownRestDay($restDay);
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
     * @return list<array{label: string, days: int|float, perDesign: bool, waiting: bool}>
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
}
