<?php

declare(strict_types=1);

namespace App\Integration\Application\Exception;

use App\Shared\Domain\Exception\DomainException;

final class IncompleteImport extends DomainException
{
    public function __construct(string $service, int $orders)
    {
        parent::__construct('integration.incomplete_import', ['service' => $service, 'count' => $orders]);
    }
}
