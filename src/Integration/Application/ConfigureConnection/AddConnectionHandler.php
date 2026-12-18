<?php

declare(strict_types=1);

namespace App\Integration\Application\ConfigureConnection;

use App\Identity\Domain\WorkspaceRepository;
use App\Integration\Application\Connectors;
use App\Integration\Domain\Exception\ServiceAlreadyAdded;
use App\Integration\Domain\ServiceConnection;
use App\Integration\Domain\ServiceConnectionRepository;
use App\Shared\Application\Transaction;
use App\Shared\Application\WorkspaceContext;
use Psr\Clock\ClockInterface;

final readonly class AddConnectionHandler
{
    public function __construct(
        private Connectors $connectors,
        private ServiceConnectionRepository $connections,
        private ConnectionCredentials $credentials,
        private WorkspaceContext $workspace,
        private WorkspaceRepository $workspaces,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(ConnectionSettings $settings): void
    {
        $description = $this->connectors->get($settings->service)->describe();
        if (null !== $this->connections->find($settings->service)) {
            throw new ServiceAlreadyAdded($description->label);
        }

        $connection = ServiceConnection::create(
            $this->workspaces->get($this->workspace->current()->id()),
            $description->key,
            [],
            $settings->salesContext ?? $description->defaultSalesContext,
            $settings->unknownItems ?? $description->defaultUnknownItems,
            $this->clock->now(),
        );
        $this->credentials->write($connection, $description, $settings->fields);
        $this->connections->add($connection);
        $this->transaction->saveChanges();
    }
}
