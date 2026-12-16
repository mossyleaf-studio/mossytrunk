<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class TickRestockPayload
{
    public function __construct(
        #[Assert\NotNull(message: 'restock.ordered.required')]
        public ?bool $ordered = null,
    ) {
    }
}
