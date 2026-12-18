<?php

declare(strict_types=1);

namespace App\Shared\Application;

interface Transaction
{
    public function saveChanges(): void;
}
