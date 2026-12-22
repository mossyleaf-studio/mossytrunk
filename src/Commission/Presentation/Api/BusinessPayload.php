<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Commission\Domain\BusinessDetails;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class BusinessPayload
{
    public function __construct(
        #[Assert\Length(max: 255)]
        public ?string $contactName = null,
        #[Assert\Regex(pattern: '/^\s*(?:(?:[0-9]\s*){14})?$/Du', message: 'customer.siret.invalid')]
        public ?string $siret = null,
        #[Assert\Length(max: 20)]
        public ?string $vatNumber = null,
    ) {
    }

    public function toBusiness(): BusinessDetails
    {
        return new BusinessDetails($this->contactName, $this->siret, $this->vatNumber);
    }
}
