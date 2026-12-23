<?php

declare(strict_types=1);

namespace App\Design\Domain\Exception;

final class FormatAlreadyExists extends InvalidDesign
{
    public function __construct(string $name)
    {
        parent::__construct('design.format_already_exists', ['name' => $name]);
    }
}
