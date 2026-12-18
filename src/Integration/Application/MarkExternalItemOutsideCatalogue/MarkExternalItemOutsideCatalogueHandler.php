<?php

declare(strict_types=1);

namespace App\Integration\Application\MarkExternalItemOutsideCatalogue;

use App\Integration\Domain\ExternalItemRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\Exception\NotFound;
use Symfony\Component\Uid\Ulid;

final readonly class MarkExternalItemOutsideCatalogueHandler
{
    public function __construct(
        private ExternalItemRepository $items,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $service, string $itemId): void
    {
        $item = $this->items->get(Ulid::fromString($itemId));
        if ($item->service() !== $service) {
            throw new NotFound('external_item', $itemId);
        }

        $item->markOutsideCatalogue();
        $this->transaction->saveChanges();
    }
}
