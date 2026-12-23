<?php

declare(strict_types=1);

namespace App\Commission\Domain\Exception;

use App\Commission\Domain\DocumentKind;

final class GeneratedDocumentNotReplaceable extends InvalidCommission
{
    public function __construct(DocumentKind $kind)
    {
        parent::__construct('commission.generated_document_not_replaceable', ['kind' => $kind->value]);
    }
}
