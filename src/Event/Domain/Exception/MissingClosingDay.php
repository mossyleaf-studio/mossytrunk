<?php

declare(strict_types=1);

namespace App\Event\Domain\Exception;

use App\Shared\Domain\Exception\FieldRefusal;

final class MissingClosingDay extends InvalidEvent implements FieldRefusal
{
    public function __construct()
    {
        parent::__construct('event.missing_closing_day');
    }

    public function field(): string
    {
        return 'closesOn';
    }
}
