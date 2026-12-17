<?php

declare(strict_types=1);

namespace App\Design\Presentation\Api;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class TickAdaptationPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'adaptation.blank')]
        public string $adaptation = '',
        #[Assert\NotNull(message: 'adaptation.done.required')]
        public ?bool $done = null,
    ) {
    }
}
