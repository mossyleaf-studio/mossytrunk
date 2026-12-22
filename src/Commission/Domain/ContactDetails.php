<?php

declare(strict_types=1);

namespace App\Commission\Domain;

use App\Shared\Domain\OptionalText;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final class ContactDetails
{
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $email;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $phone;

    public function __construct(?string $email = null, ?string $phone = null)
    {
        $this->email = OptionalText::of($email);
        $this->phone = OptionalText::of($phone);
    }

    public function email(): ?string
    {
        return $this->email;
    }

    public function phone(): ?string
    {
        return $this->phone;
    }
}
