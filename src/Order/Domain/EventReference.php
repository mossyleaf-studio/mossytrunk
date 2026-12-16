<?php

declare(strict_types=1);

namespace App\Order\Domain;

use App\Shared\Domain\DateRange;
use Symfony\Component\Uid\Ulid;

final readonly class EventReference
{
    public function __construct(
        public Ulid $id,
        public string $name,
        private DateRange $period,
    ) {
    }

    public function covers(\DateTimeImmutable $moment): bool
    {
        return $this->period->covers($moment);
    }
}
