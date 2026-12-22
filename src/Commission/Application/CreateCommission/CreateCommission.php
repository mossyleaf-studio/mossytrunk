<?php

declare(strict_types=1);

namespace App\Commission\Application\CreateCommission;

use App\Commission\Domain\CommissionItem;

final readonly class CreateCommission
{
    /**
     * @param list<CommissionItem> $items
     */
    public function __construct(
        public string $customerId,
        public string $title,
        public \DateTimeImmutable $date,
        public ?string $note,
        public array $items,
    ) {
    }
}
