<?php

declare(strict_types=1);

namespace App\Design\Domain\Exception;

final class FormatInUse extends InvalidDesign
{
    public function __construct(string $name, int $designs)
    {
        parent::__construct('design.format_in_use', ['name' => $name, 'designs' => $designs]);
    }
}
