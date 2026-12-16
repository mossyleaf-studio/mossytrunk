<?php

declare(strict_types=1);

namespace App\Accounting\Domain\Exception;

final class UnknownDeclarationPeriod extends InvalidDeclaration
{
    public function __construct(string $key)
    {
        parent::__construct('accounting.unknown_period', ['period' => $key]);
    }
}
