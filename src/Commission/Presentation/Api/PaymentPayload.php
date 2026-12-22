<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Shared\Domain\BusinessTime;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class PaymentPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'date.required')]
        #[Assert\Date(message: 'date.invalid')]
        public string $paidOn = '',
    ) {
    }

    public function day(): \DateTimeImmutable
    {
        return BusinessTime::at($this->paidOn);
    }
}
