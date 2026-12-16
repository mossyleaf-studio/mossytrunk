<?php

declare(strict_types=1);

namespace App\Design\Application;

use App\Design\Domain\Exception\GabaritAlreadyExists;
use App\Design\Domain\Gabarit;
use App\Design\Domain\GabaritRepository;

final readonly class GabaritAvailability
{
    public function __construct(private GabaritRepository $gabarits)
    {
    }

    public function assertNameFree(string $name, ?Gabarit $owner = null): void
    {
        $namesake = $this->gabarits->findByName($name);
        if (null !== $namesake && $namesake !== $owner) {
            throw new GabaritAlreadyExists($namesake->name());
        }
    }
}
