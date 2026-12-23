<?php

declare(strict_types=1);

namespace App\Design\Domain\Exception;

final class AlreadyDeclined extends InvalidDesign
{
    public function __construct(string $format)
    {
        parent::__construct('design.already_declined', ['format' => $format]);
    }
}
