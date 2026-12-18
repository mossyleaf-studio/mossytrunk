<?php

declare(strict_types=1);

namespace App\Integration\Application\DisconnectService;

use App\Integration\Application\ServiceTokens;
use App\Integration\Domain\ServiceConnectionRepository;
use App\Shared\Application\Transaction;

final readonly class DisconnectServiceHandler
{
    public function __construct(
        private ServiceConnectionRepository $connections,
        private ServiceTokens $tokens,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $service): void
    {
        $this->tokens->disconnect($this->connections->get($service));
        $this->transaction->saveChanges();
    }
}
