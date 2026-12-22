<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Domain\BillingAddress;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class AddressPayload
{
    public function __construct(
        #[Assert\Length(max: 255)]
        public ?string $street = null,
        #[Assert\Length(max: 20)]
        public ?string $postcode = null,
        #[Assert\Length(max: 255)]
        public ?string $city = null,
        #[Assert\Length(max: 255)]
        public ?string $country = null,
    ) {
    }

    public function toAddress(): BillingAddress
    {
        return new BillingAddress($this->street, $this->postcode, $this->city, $this->country);
    }
}
