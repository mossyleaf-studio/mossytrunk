<?php

declare(strict_types=1);

namespace App\Integration\Application;

use App\Integration\Application\Exception\ServiceNotAdded;
use App\Integration\Domain\ServiceConnection;
use App\Integration\Domain\ServiceConnectionRepository;

final readonly class AddedConnection
{
    public function __construct(private ServiceConnectionRepository $connections)
    {
    }

    public function of(SalesConnector $connector): ServiceConnection
    {
        $description = $connector->describe();

        return $this->connections->find($description->key) ?? throw new ServiceNotAdded($description->label);
    }
}
