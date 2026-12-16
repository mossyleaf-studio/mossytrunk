<?php

declare(strict_types=1);

namespace App\Design\Domain\Exception;

final class DeclinationAlreadyProduced extends InvalidDesign
{
    public function __construct(string $declination)
    {
        parent::__construct('design.adaptation_already_produced', ['name' => $declination]);
    }
}
