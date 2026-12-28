<?php

declare(strict_types=1);

namespace App\Event\Domain\Exception;

use App\Shared\Domain\Exception\FieldRefusal;

final class ApplicationOpensAfterEvent extends InvalidEvent implements FieldRefusal
{
    public function __construct()
    {
        parent::__construct('event.opening_after_event');
    }

    public function field(): string
    {
        return 'opensOn';
    }
}
