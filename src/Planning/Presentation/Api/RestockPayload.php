<?php

declare(strict_types=1);

namespace App\Planning\Presentation\Api;

use App\Shared\Domain\Limit;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class RestockPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'supplier.invalid')]
        #[Assert\Ulid(message: 'supplier.invalid')]
        public string $supplierId = '',
        #[Assert\Length(max: 255)]
        public ?string $note = null,
        #[Assert\NotBlank(message: 'restock.event.required')]
        #[Assert\Ulid(message: 'event.invalid')]
        public ?string $eventId = null,
        #[Assert\LessThanOrEqual(Limit::DAYS, message: 'count.tooLarge')]
        public int $leadDays = 0,
    ) {
    }
}
