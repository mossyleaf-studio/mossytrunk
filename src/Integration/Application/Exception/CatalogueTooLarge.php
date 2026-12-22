<?php

declare(strict_types=1);

namespace App\Integration\Application\Exception;

use App\Shared\Domain\Exception\DomainException;

final class CatalogueTooLarge extends DomainException
{
    public function __construct(string $service, int $maxBytes)
    {
        parent::__construct('integration.catalogue_too_large', ['service' => $service, 'max' => $maxBytes / (1024 * 1024)]);
    }
}
