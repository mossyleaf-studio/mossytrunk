<?php

declare(strict_types=1);

namespace App\Design\Application\WorkOnCollection;

use App\Design\Domain\DesignCollectionRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class WorkOnCollectionHandler
{
    public function __construct(
        private DesignCollectionRepository $collections,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $collectionId, bool $current): void
    {
        $this->collections->get(Ulid::fromString($collectionId))->workOn($current);
        $this->transaction->saveChanges();
    }
}
