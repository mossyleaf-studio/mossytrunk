<?php

declare(strict_types=1);

namespace App\Commission\Application\Exception;

use App\Commission\Domain\DocumentKind;
use App\Commission\Domain\Exception\InvalidCommission;

final class NoDocumentTemplate extends InvalidCommission
{
    public function __construct(DocumentKind $kind)
    {
        parent::__construct('commission.no_template', ['kind' => $kind->value]);
    }
}
