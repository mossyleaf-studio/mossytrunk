<?php

declare(strict_types=1);

namespace App\Integration\Application\Exception;

use App\Shared\Domain\Exception\DomainException;

final class OrderNotImported extends DomainException
{
    public function __construct(string $reference)
    {
        parent::__construct('integration.order_not_imported', ['reference' => $reference]);
    }
}
