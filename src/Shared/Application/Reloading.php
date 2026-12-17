<?php

declare(strict_types=1);

namespace App\Shared\Application;

interface Reloading
{
    public function reload(object $entity): void;
}
