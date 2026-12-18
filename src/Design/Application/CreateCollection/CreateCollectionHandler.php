<?php

declare(strict_types=1);

namespace App\Design\Application\CreateCollection;

use App\Design\Domain\DesignCollection;
use App\Design\Domain\DesignCollectionRepository;
use App\Shared\Application\Transaction;
use App\Shared\Application\WorkspaceContext;
use Symfony\Component\Uid\Ulid;

final readonly class CreateCollectionHandler
{
    public function __construct(
        private DesignCollectionRepository $collections,
        private WorkspaceContext $workspace,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $name, ?string $description): Ulid
    {
        $collection = DesignCollection::start($this->workspace->current(), $name, $description);
        $this->collections->add($collection);
        $this->transaction->saveChanges();

        return $collection->id();
    }
}
