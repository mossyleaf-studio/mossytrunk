<?php

declare(strict_types=1);

namespace App\Commission\Domain;

use App\Commission\Domain\Exception\InvalidSiret;
use App\Shared\Domain\OptionalText;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final class BusinessDetails
{
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $contactName;

    #[ORM\Column(length: 14, nullable: true)]
    private ?string $siret;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $vatNumber;

    public function __construct(?string $contactName = null, ?string $siret = null, ?string $vatNumber = null)
    {
        $siret = OptionalText::of(preg_replace('/\s+/u', '', $siret ?? ''));
        if (null !== $siret && 1 !== preg_match('/^[0-9]{14}$/D', $siret)) {
            throw new InvalidSiret();
        }

        $this->contactName = OptionalText::of($contactName);
        $this->siret = $siret;
        $this->vatNumber = OptionalText::of($vatNumber);
    }

    public function contactName(): ?string
    {
        return $this->contactName;
    }

    public function siret(): ?string
    {
        return $this->siret;
    }

    public function vatNumber(): ?string
    {
        return $this->vatNumber;
    }
}
