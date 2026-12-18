<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

final class ReferenceTooLong extends InvalidReference
{
    public function __construct(int $max)
    {
        parent::__construct('shared.reference_too_long', ['max' => $max]);
    }
}
