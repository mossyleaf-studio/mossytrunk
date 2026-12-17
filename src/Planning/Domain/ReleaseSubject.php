<?php

declare(strict_types=1);

namespace App\Planning\Domain;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\Uid\Ulid;

#[ORM\Embeddable]
final readonly class ReleaseSubject
{
    private function __construct(
        #[ORM\Column(type: UlidType::NAME, unique: true, nullable: true)]
        private ?Ulid $collectionId,
        #[ORM\Column(type: UlidType::NAME, unique: true, nullable: true)]
        private ?Ulid $designId,
    ) {
    }

    public static function collection(Ulid $collectionId): self
    {
        return new self($collectionId, null);
    }

    public static function design(Ulid $designId): self
    {
        return new self(null, $designId);
    }

    public function collectionId(): ?Ulid
    {
        return $this->collectionId;
    }

    public function designId(): ?Ulid
    {
        return $this->designId;
    }
}
