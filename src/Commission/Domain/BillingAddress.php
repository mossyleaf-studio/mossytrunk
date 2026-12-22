<?php

declare(strict_types=1);

namespace App\Commission\Domain;

use App\Shared\Domain\OptionalText;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final class BillingAddress
{
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $street;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $postcode;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $city;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $country;

    public function __construct(?string $street = null, ?string $postcode = null, ?string $city = null, ?string $country = null)
    {
        $this->street = OptionalText::of($street);
        $this->postcode = OptionalText::of($postcode);
        $this->city = OptionalText::of($city);
        $this->country = OptionalText::of($country);
    }

    public function street(): ?string
    {
        return $this->street;
    }

    public function postcode(): ?string
    {
        return $this->postcode;
    }

    public function city(): ?string
    {
        return $this->city;
    }

    public function country(): ?string
    {
        return $this->country;
    }
}
