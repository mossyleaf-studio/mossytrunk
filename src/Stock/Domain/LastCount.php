<?php

declare(strict_types=1);

namespace App\Stock\Domain;

use Symfony\Component\Uid\Ulid;

final readonly class LastCount
{
    public function __construct(private ?Ulid $checkId)
    {
    }

    public function isAfter(Ulid $id): bool
    {
        return null !== $this->checkId && $this->checkId->compare($id) > 0;
    }

    public function countsAlone(Ulid $id, self $other): bool
    {
        return $this->isAfter($id) && !$other->isAfter($id);
    }

    public function orLater(?Ulid $other): ?Ulid
    {
        return null !== $other && !$this->isAfter($other) ? $other : $this->checkId;
    }
}
