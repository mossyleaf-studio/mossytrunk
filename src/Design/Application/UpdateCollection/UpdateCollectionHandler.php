<?php

declare(strict_types=1);

namespace App\Design\Application\UpdateCollection;

use App\Design\Domain\DesignCollectionRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class UpdateCollectionHandler
{
    public function __construct(
        private DesignCollectionRepository $collections,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $collectionId, string $name, ?string $description): void
    {
        $this->collections->get(Ulid::fromString($collectionId))->describe($name, $description);
        $this->transaction->saveChanges();
    }
}
