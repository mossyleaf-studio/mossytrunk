<?php

declare(strict_types=1);

namespace App\Commission\Application\Exception;

use App\Commission\Domain\Exception\InvalidCommission;

final class MissingPlaceholder extends InvalidCommission
{
    public function __construct(string $name)
    {
        parent::__construct('commission.missing_placeholder', ['name' => $name]);
    }
}
