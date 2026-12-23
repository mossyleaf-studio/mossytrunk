<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use App\Identity\Domain\Workspace;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'mossydew_link')]
#[ORM\UniqueConstraint(name: 'mossydew_link_user', columns: ['user_id'])]
class MossyDewLink
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\ManyToOne(targetEntity: Workspace::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\Column(type: UlidType::NAME)]
    private Ulid $userId;

    #[ORM\Column(type: Types::TEXT)]
    private string $token;

    #[ORM\Column(length: 40, nullable: true)]
    private ?string $projectId = null;

    #[ORM\Column(length: 40, nullable: true)]
    private ?string $changesCursor = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $syncedAt = null;

    #[ORM\Column(length: 20, nullable: true, enumType: SyncFailure::class)]
    private ?SyncFailure $failure = null;

    private function __construct(Workspace $workspace, Ulid $userId, string $sealedToken)
    {
        $this->id = new Ulid();
        $this->workspace = $workspace;
        $this->userId = $userId;
        $this->token = $sealedToken;
    }

    public static function of(Workspace $workspace, Ulid $userId, string $sealedToken): self
    {
        return new self($workspace, $userId, $sealedToken);
    }

    public function chooseProject(string $projectId): void
    {
        $this->projectId = $projectId;
    }

    public function readUpTo(string $cursor): void
    {
        $this->changesCursor = $cursor;
    }

    public function synced(\DateTimeImmutable $now): void
    {
        $this->syncedAt = $now;
        $this->failure = null;
    }

    public function failed(SyncFailure $failure): void
    {
        $this->failure = $failure;
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function workspace(): Workspace
    {
        return $this->workspace;
    }

    public function userId(): Ulid
    {
        return $this->userId;
    }

    public function token(): string
    {
        return $this->token;
    }

    public function projectId(): ?string
    {
        return $this->projectId;
    }

    public function cursor(): ?string
    {
        return $this->changesCursor;
    }

    public function syncedAt(): ?\DateTimeImmutable
    {
        return $this->syncedAt;
    }

    public function failure(): ?SyncFailure
    {
        return $this->failure;
    }
}
