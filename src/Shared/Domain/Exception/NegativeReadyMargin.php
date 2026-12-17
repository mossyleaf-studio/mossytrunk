<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

final class NegativeReadyMargin extends DomainException
{
    public function __construct()
    {
        parent::__construct('event.negative_ready_margin');
    }
}
