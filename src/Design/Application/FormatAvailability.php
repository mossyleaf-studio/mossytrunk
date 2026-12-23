<?php

declare(strict_types=1);

namespace App\Design\Application;

use App\Design\Domain\Exception\FormatAlreadyExists;
use App\Design\Domain\Format;
use App\Design\Domain\FormatRepository;

final readonly class FormatAvailability
{
    public function __construct(private FormatRepository $formats)
    {
    }

    public function assertNameFree(string $name, ?Format $owner = null): void
    {
        $namesake = $this->formats->findByName($name);
        if (null !== $namesake && $namesake !== $owner) {
            throw new FormatAlreadyExists($namesake->name());
        }
    }
}
