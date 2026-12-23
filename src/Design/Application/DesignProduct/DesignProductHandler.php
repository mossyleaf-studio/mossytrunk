<?php

declare(strict_types=1);

namespace App\Design\Application\DesignProduct;

use App\Design\Application\DeclinedFormats;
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
        private DeclinedFormats $formats,
        private DesignRepository $designs,
        private DesignCollectionRepository $collections,
        private WorkspaceContext $workspace,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $productId, string $formatId, ?string $collectionId = null): Ulid
    {
        $product = $this->products->get($productId);
        $format = $this->formats->of($formatId, $product);
        $collection = null === $collectionId ? null : $this->collections->get(Ulid::fromString($collectionId));
        $design = Design::start($this->workspace->current(), $product->name(), $this->clock->now(), $collection);
        $design->adopt($format, $product->id(), $product->name(), $product->sellingPrice(), $product->variants(), $this->clock->now());
        $this->designs->add($design);
        $this->transaction->saveChanges();

        return $design->id();
    }
}
