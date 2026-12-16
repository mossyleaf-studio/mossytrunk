<?php

declare(strict_types=1);

namespace App\Application\Integration\DisconnectService;

use App\Application\Integration\ServiceTokens;
use App\Application\Transaction;
use App\Domain\Integration\ServiceConnectionRepository;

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
        $this->transaction->commit();
    }
}
