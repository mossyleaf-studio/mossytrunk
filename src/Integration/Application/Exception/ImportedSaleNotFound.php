<?php

declare(strict_types=1);

namespace App\Integration\Application\Exception;

use App\Shared\Domain\Exception\DomainException;

final class ImportedSaleNotFound extends DomainException
{
    public function __construct(string $label, string $externalId)
    {
        parent::__construct('integration.imported_sale_not_found', ['service' => $label, 'id' => $externalId]);
    }
}
