<?php

declare(strict_types=1);

namespace App\Commission\Application\Exception;

use App\Shared\Domain\Exception\DomainException;

final class DocumentTooLarge extends DomainException
{
    public function __construct(int $maxBytes)
    {
        parent::__construct('commission.document_too_large', ['max' => $maxBytes / (1024 * 1024)]);
    }
}
