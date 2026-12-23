<?php

declare(strict_types=1);

namespace App\Design\Domain\Exception;

final class UnknownDesignVariant extends InvalidDesign
{
    public function __construct(string $designName, string $label)
    {
        parent::__construct('design.unknown_variant', ['design' => $designName, 'variant' => $label]);
    }
}
