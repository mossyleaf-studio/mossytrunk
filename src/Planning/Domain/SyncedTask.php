<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use App\Identity\Domain\Workspace;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'mossydew_task')]
#[ORM\UniqueConstraint(name: 'mossydew_task_step', columns: ['link_id', 'release_id', 'step'])]
class SyncedTask
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\ManyToOne(targetEntity: MossyDewLink::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private MossyDewLink $link;

    #[ORM\Column(type: UlidType::NAME)]
    private Ulid $releaseId;

    #[ORM\Column(type: Types::TEXT)]
    private string $step;

    #[ORM\Column(length: 40)]
    private string $taskId;

    #[ORM\Column(type: Types::TEXT)]
    private string $title;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $plannedOn;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $dueOn;

    #[ORM\Column(length: 40, nullable: true)]
    private ?string $projectId;

    #[ORM\Column]
    private bool $done = false;

    #[ORM\Column]
    private bool $gone = false;

    private function __construct(MossyDewLink $link, Ulid $releaseId, string $step, string $taskId, TaskContent $shown)
    {
        $this->id = new Ulid();
        $this->workspace = $link->workspace();
        $this->link = $link;
        $this->releaseId = $releaseId;
        $this->step = $step;
        $this->taskId = $taskId;
        $this->title = $shown->title;
        $this->plannedOn = $shown->plannedOn;
        $this->dueOn = $shown->dueOn;
        $this->projectId = $shown->projectId;
    }

    public static function of(MossyDewLink $link, Ulid $releaseId, string $step, string $taskId, TaskContent $shown): self
    {
        return new self($link, $releaseId, $step, $taskId, $shown);
    }

    public static function keyOf(Ulid $releaseId, string $step): string
    {
        return $releaseId.':'.$step;
    }

    public function observed(TaskContent $shown): void
    {
        $this->title = $shown->title;
        $this->plannedOn = $shown->plannedOn;
        $this->dueOn = $shown->dueOn;
        $this->done = $shown->done;
    }

    public function movedTo(?string $projectId): void
    {
        $this->projectId = $projectId;
    }

    public function vanish(): void
    {
        $this->gone = true;
    }

    public function matches(TaskContent $wanted): bool
    {
        return $this->done === $wanted->done
            && ($wanted->done || [$this->title, $this->plannedOn, $this->dueOn, $this->projectId] === [$wanted->title, $wanted->plannedOn, $wanted->dueOn, $wanted->projectId]);
    }

    public function key(): string
    {
        return self::keyOf($this->releaseId, $this->step);
    }

    public function releaseId(): Ulid
    {
        return $this->releaseId;
    }

    public function step(): string
    {
        return $this->step;
    }

    public function taskId(): string
    {
        return $this->taskId;
    }

    public function projectId(): ?string
    {
        return $this->projectId;
    }

    public function isDone(): bool
    {
        return $this->done;
    }

    public function isGone(): bool
    {
        return $this->gone;
    }
}
