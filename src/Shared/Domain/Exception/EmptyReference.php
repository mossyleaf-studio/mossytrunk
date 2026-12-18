<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

final class EmptyReference extends InvalidReference
{
    public function __construct()
    {
        parent::__construct('shared.empty_reference');
    }
}
