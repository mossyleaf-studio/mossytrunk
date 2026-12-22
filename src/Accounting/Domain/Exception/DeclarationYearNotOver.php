<?php

declare(strict_types=1);

namespace App\Accounting\Domain\Exception;

final class DeclarationYearNotOver extends InvalidDeclaration
{
    public function __construct(int $year)
    {
        parent::__construct('accounting.year_not_over', ['year' => (string) $year]);
    }
}
