<?php

declare(strict_types=1);

namespace App\Tests\Support\WorkspaceFilters;

use App\Identity\Domain\Workspace;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware;

final class NeutralisedFilters implements Middleware
{
    public static bool $sql = false;

    public static ?Workspace $owner = null;

    public function wrap(Driver $driver): Driver
    {
        return new NeutralisingDriver($driver);
    }

    public static function reset(): void
    {
        self::$sql = false;
        self::$owner = null;
    }
}
