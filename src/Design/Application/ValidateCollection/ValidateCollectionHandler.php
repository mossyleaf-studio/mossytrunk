<?php

declare(strict_types=1);

namespace App\Design\Application\ValidateCollection;

use App\Design\Application\DesignProduction;
use App\Design\Domain\DesignCollectionRepository;
use App\Design\Domain\DesignRepository;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class ValidateCollectionHandler
{
    public function __construct(
        private DesignCollectionRepository $collections,
        private DesignRepository $designs,
        private DesignProduction $production,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $collectionId): int
    {
        $id = $this->collections->get(Ulid::fromString($collectionId))->id();
        $created = 0;
        foreach ($this->designs->inCollection($id) as $design) {
            if ([] !== $design->pendingRenditions()) {
                $created += $this->production->produce($design);
            }
        }
        $this->transaction->saveChanges();

        return $created;
    }
}
