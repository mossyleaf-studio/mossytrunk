<?php

declare(strict_types=1);

namespace App\Event\Domain\Exception;

use App\Shared\Domain\Exception\FieldRefusal;

final class InvalidApplicationLink extends InvalidEvent implements FieldRefusal
{
    public function __construct()
    {
        parent::__construct('event.invalid_application_link');
    }

    public function field(): string
    {
        return 'applicationLink';
    }
}
