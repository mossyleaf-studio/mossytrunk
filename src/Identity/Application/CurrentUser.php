<?php

declare(strict_types=1);

namespace App\Identity\Application;

use App\Identity\Domain\User;

interface CurrentUser
{
    public function get(): User;
}
