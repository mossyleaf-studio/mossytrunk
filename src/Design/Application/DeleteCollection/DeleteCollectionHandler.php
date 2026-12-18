<?php

declare(strict_types=1);

namespace App\Design\Application\DeleteCollection;

use App\Design\Domain\DesignCollectionRepository;
use App\Design\Domain\DesignRepository;
use App\Discount\Application\DiscountTargetUpkeep;
use App\Shared\Application\Transaction;
use Symfony\Component\Uid\Ulid;

final readonly class DeleteCollectionHandler
{
    public function __construct(
        private DesignCollectionRepository $collections,
        private DesignRepository $designs,
        private DiscountTargetUpkeep $discountTargets,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $collectionId): void
    {
        $collection = $this->collections->get(Ulid::fromString($collectionId));

        foreach ($this->designs->inCollection($collection->id()) as $design) {
            $design->leaveCollection();
        }
        $this->discountTargets->collectionRemoved($collection->id(), $collection->name());
        $this->collections->remove($collection);
        $this->transaction->saveChanges();
    }
}
