<?php

declare(strict_types=1);

namespace App\Integration\Application\RemoveConnection;

use App\Integration\Application\ServiceTokens;
use App\Integration\Domain\ServiceConnectionRepository;
use App\Shared\Application\Transaction;

final readonly class RemoveConnectionHandler
{
    public function __construct(
        private ServiceConnectionRepository $connections,
        private ServiceTokens $tokens,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $service): void
    {
        $connection = $this->connections->get($service);
        $this->tokens->forget($connection);
        $this->connections->remove($connection);
        $this->transaction->saveChanges();
    }
}
