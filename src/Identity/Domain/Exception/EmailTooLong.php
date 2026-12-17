<?php

declare(strict_types=1);

namespace App\Identity\Domain\Exception;

final class EmailTooLong extends InvalidAccount
{
    public function __construct(int $max)
    {
        parent::__construct('identity.email_too_long', ['max' => $max]);
    }
}
