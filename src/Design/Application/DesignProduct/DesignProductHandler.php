<?php

declare(strict_types=1);

namespace App\Design\Application\DesignProduct;

use App\Design\Application\ProductAdoption;
use App\Design\Application\UndesignedProducts;
use App\Design\Domain\Design;
use App\Design\Domain\DesignCollectionRepository;
use App\Design\Domain\DesignRepository;
use App\Shared\Application\Transaction;
use App\Shared\Application\WorkspaceContext;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class DesignProductHandler
{
    public function __construct(
        private UndesignedProducts $products,
        private ProductAdoption $adoption,
        private DesignRepository $designs,
        private DesignCollectionRepository $collections,
        private WorkspaceContext $workspace,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $productId, ?string $collectionId = null): Ulid
    {
        $product = $this->products->get($productId);
        $collection = null === $collectionId ? null : $this->collections->get(Ulid::fromString($collectionId));
        $design = Design::start($this->workspace->current(), $product->name(), $this->clock->now(), $collection);
        $this->adoption->adopt($design, $product);
        $this->designs->add($design);
        $this->transaction->saveChanges();

        return $design->id();
    }
}
