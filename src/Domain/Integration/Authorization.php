<?php

declare(strict_types=1);

namespace App\Domain\Integration;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final readonly class Authorization
{
    private function __construct(
        #[ORM\Column(length: 64, nullable: true)]
        private ?string $accountId,
        #[ORM\Column(length: 255, nullable: true)]
        private ?string $accountName,
        #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
        private ?\DateTimeImmutable $tokenExpiresAt,
    ) {
    }

    public static function none(): self
    {
        return new self(null, null, null);
    }

    public static function of(string $accountId, string $accountName, \DateTimeImmutable $tokenExpiresAt): self
    {
        return new self($accountId, mb_substr($accountName, 0, 255), $tokenExpiresAt);
    }

    public function renewedUntil(\DateTimeImmutable $tokenExpiresAt): self
    {
        return new self($this->accountId, $this->accountName, $tokenExpiresAt);
    }

    public function isGranted(): bool
    {
        return null !== $this->accountId;
    }

    public function accountId(): ?string
    {
        return $this->accountId;
    }

    public function accountName(): ?string
    {
        return $this->accountName;
    }

    public function tokenExpiresAt(): ?\DateTimeImmutable
    {
        return $this->tokenExpiresAt;
    }
}
