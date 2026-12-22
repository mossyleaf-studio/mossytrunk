<?php

declare(strict_types=1);

namespace App\Integration\Application;

use App\Integration\Domain\ServiceConnectionRepository;

final readonly class RefundsAtSource
{
    public function __construct(private Connectors $connectors, private ServiceConnectionRepository $connections)
    {
    }

    /**
     * @return array{url: ?string}|null
     */
    public function of(string $source): ?array
    {
        $connector = $this->connectors->has($source) ? $this->connectors->get($source) : null;
        if (!$connector instanceof CancellationAtSource) {
            return null;
        }
        $connection = $this->connections->find($source);

        return ['url' => null === $connection ? null : $connector->ordersAdminUrl(new Credentials($connection->settings()))];
    }
}
