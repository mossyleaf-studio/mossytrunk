<?php

declare(strict_types=1);

namespace App\Identity\Application;

interface SingleSignOn
{
    public function signInUrl(): string;

    public function signOutUrl(): string;
}
