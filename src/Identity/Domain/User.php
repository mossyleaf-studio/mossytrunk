<?php

declare(strict_types=1);

namespace App\Identity\Domain;

use App\Identity\Domain\Exception\EmailAlreadyUsed;
use App\Identity\Domain\Exception\InvalidEmail;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
class User
{
    #[ORM\Id]
    #[ORM\Column(type: UlidType::NAME, unique: true)]
    private Ulid $id;

    #[ORM\Column(length: 180, unique: true)]
    private string $email;

    #[ORM\Column(length: 255, unique: true, nullable: true)]
    private ?string $accountId = null;

    #[ORM\ManyToOne(targetEntity: Workspace::class, fetch: 'EAGER')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Workspace $workspace;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(length: 2, nullable: true, enumType: Language::class)]
    private ?Language $language = null;

    #[ORM\Column(length: 7, nullable: true)]
    private ?string $themeBackground = null;

    #[ORM\Column(length: 7, nullable: true)]
    private ?string $themeAccent = null;

    private function __construct(Ulid $id, string $email, Workspace $workspace, \DateTimeImmutable $now)
    {
        $this->id = $id;
        $this->createdAt = $now;
        $this->email = self::normalizeEmail($email);
        $this->workspace = $workspace;
    }

    public static function join(string $accountId, string $email, Workspace $workspace, \DateTimeImmutable $now): self
    {
        $user = new self(new Ulid(), $email, $workspace, $now);
        $user->linkAccount($accountId);

        return $user;
    }

    public static function normalizeEmail(string $email): string
    {
        $email = mb_strtolower(trim($email));
        if (false === filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            throw new InvalidEmail($email);
        }

        return $email;
    }

    public function linkAccount(string $accountId): void
    {
        if (null !== $this->accountId) {
            throw new EmailAlreadyUsed($this->email);
        }
        $this->accountId = $accountId;
    }

    public function changeEmail(string $email): void
    {
        $this->email = self::normalizeEmail($email);
    }

    public function speak(Language $language): void
    {
        $this->language = $language;
    }

    public function language(): ?Language
    {
        return $this->language;
    }

    public function wear(Theme $theme): void
    {
        $this->themeBackground = $theme->background;
        $this->themeAccent = $theme->accent;
    }

    public function theme(): ?Theme
    {
        if (null === $this->themeBackground || null === $this->themeAccent) {
            return null;
        }

        return Theme::of($this->themeBackground, $this->themeAccent);
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function email(): string
    {
        return $this->email;
    }

    public function accountId(): ?string
    {
        return $this->accountId;
    }

    public function workspace(): Workspace
    {
        return $this->workspace;
    }
}
