<?php

declare(strict_types=1);

namespace App\Commission\Presentation\Api;

use App\Shared\Domain\BusinessTime;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class GenerationPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'date.required', allowNull: true)]
        #[Assert\Date(message: 'date.invalid')]
        public ?string $issuedOn = null,
    ) {
    }

    public function day(): ?\DateTimeImmutable
    {
        return null === $this->issuedOn ? null : BusinessTime::at($this->issuedOn);
    }
}
