<?php

declare(strict_types=1);

namespace App\Event\Domain\Exception;

use App\Shared\Domain\Exception\FieldRefusal;

final class ApplicationClosesBeforeOpening extends InvalidEvent implements FieldRefusal
{
    public function __construct()
    {
        parent::__construct('event.closing_before_opening');
    }

    public function field(): string
    {
        return 'closesOn';
    }
}
