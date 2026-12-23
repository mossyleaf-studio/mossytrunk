<?php

declare(strict_types=1);

namespace App\Design\Domain\Exception;

final class DuplicateDesignVariant extends InvalidDesign
{
    public function __construct(string $label)
    {
        parent::__construct('design.duplicate_variant', ['variant' => $label]);
    }
}
