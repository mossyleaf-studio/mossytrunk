<?php

declare(strict_types=1);

namespace App\Identity\Domain;

use App\Identity\Domain\Exception\EmailAlreadyUsed;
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

    #[ORM\Column(length: 180, unique: true, nullable: true)]
    private ?string $email;

    #[ORM\Column]
    private bool $emailVerified = false;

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

    #[ORM\Column(options: ['default' => false])]
    private bool $newProductPage = false;

    private function __construct(Ulid $id, Email $email, Workspace $workspace, \DateTimeImmutable $now)
    {
        $this->id = $id;
        $this->createdAt = $now;
        $this->email = $email->value;
        $this->workspace = $workspace;
    }

    public static function join(string $accountId, Email $email, Workspace $workspace, \DateTimeImmutable $now): self
    {
        $user = new self(new Ulid(), $email, $workspace, $now);
        $user->linkAccount($accountId);

        return $user;
    }

    public function linkAccount(string $accountId): void
    {
        if (null !== $this->accountId) {
            throw new EmailAlreadyUsed($this->email ?? '');
        }
        $this->accountId = $accountId;
    }

    public function changeEmail(Email $email): void
    {
        $this->email = $email->value;
        $this->emailVerified = true;
    }

    public function holdsUnverifiedEmailOfAnotherAccount(string $accountId): bool
    {
        return !$this->emailVerified && null !== $this->accountId && $this->accountId !== $accountId;
    }

    public function releaseEmail(): void
    {
        $this->email = null;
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

    public function turnNewProductPage(bool $on): void
    {
        $this->newProductPage = $on;
    }

    public function usesNewProductPage(): bool
    {
        return $this->newProductPage;
    }

    public function id(): Ulid
    {
        return $this->id;
    }

    public function email(): ?string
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
