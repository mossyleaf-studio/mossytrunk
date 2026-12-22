<?php

declare(strict_types=1);

namespace App\Commission\Domain;

use App\Commission\Domain\Exception\InvalidPaymentDays;
use App\Commission\Domain\Exception\InvalidSiret;
use App\Shared\Domain\OptionalText;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final class SellerDetails
{
    public const int DEFAULT_PAYMENT_DAYS = 30;
    private const int MAX_PAYMENT_DAYS = 365;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $name;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $address;

    #[ORM\Column(length: 14, nullable: true)]
    private ?string $siret;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $vatMention;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $paymentTerms;

    #[ORM\Column(options: ['default' => self::DEFAULT_PAYMENT_DAYS])]
    private int $paymentDays;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $latePenaltyRate;

    public function __construct(?string $name = null, ?string $address = null, ?string $siret = null, ?string $vatMention = null, ?string $paymentTerms = null, int $paymentDays = self::DEFAULT_PAYMENT_DAYS, ?string $latePenaltyRate = null)
    {
        $siret = OptionalText::of(preg_replace('/\s+/u', '', $siret ?? ''));
        if (null !== $siret && 1 !== preg_match('/^[0-9]{14}$/D', $siret)) {
            throw new InvalidSiret();
        }
        if ($paymentDays < 0 || $paymentDays > self::MAX_PAYMENT_DAYS) {
            throw new InvalidPaymentDays(self::MAX_PAYMENT_DAYS);
        }

        $this->name = OptionalText::of($name);
        $this->address = OptionalText::of($address);
        $this->siret = $siret;
        $this->vatMention = OptionalText::of($vatMention);
        $this->paymentTerms = OptionalText::of($paymentTerms);
        $this->paymentDays = $paymentDays;
        $this->latePenaltyRate = OptionalText::of($latePenaltyRate);
    }

    public function name(): ?string
    {
        return $this->name;
    }

    public function address(): ?string
    {
        return $this->address;
    }

    public function siret(): ?string
    {
        return $this->siret;
    }

    public function vatMention(): ?string
    {
        return $this->vatMention;
    }

    public function paymentTerms(): ?string
    {
        return $this->paymentTerms;
    }

    public function paymentDays(): int
    {
        return $this->paymentDays;
    }

    public function latePenaltyRate(): ?string
    {
        return $this->latePenaltyRate;
    }
}
