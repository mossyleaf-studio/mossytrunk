<?php

declare(strict_types=1);

namespace App\Shared\Application;

interface DatabaseProbe
{
    public function answers(): bool;
}
