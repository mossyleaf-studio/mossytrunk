<?php

declare(strict_types=1);

namespace App\Product\Application\MoveVariant;

use App\Discount\Application\DiscountTargetUpkeep;
use App\Product\Domain\Product;
use App\Product\Domain\ProductRepository;
use App\Shared\Application\Transaction;
use App\Shared\Domain\OptionalText;
use App\Shared\Domain\SellableItem;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class MoveVariantHandler
{
    public function __construct(
        private ProductRepository $products,
        private DiscountTargetUpkeep $discountTargets,
        private MoveTarget $targets,
        private SalesHistoryMove $salesHistory,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(MoveVariant $command): Ulid
    {
        $source = $this->products->get(Ulid::fromString($command->productId));
        $variant = OptionalText::of($command->variant);
        $source->sellable($variant);

        $target = $this->targets->of($command, $source);
        $targetVariant = OptionalText::of($command->targetVariant);
        $to = $target->sellable($targetVariant);
        ($this->salesHistory)($source, $variant, $target, $targetVariant, $to);
        $this->retire($source, $variant, $target, $to);

        $this->transaction->saveChanges();

        return $target->id();
    }

    private function retire(Product $source, ?string $variant, Product $target, SellableItem $to): void
    {
        if (null !== $variant) {
            $source->removeVariant($variant);
        }
        if (null !== $variant && $source->hasVariants()) {
            $source->prices()->byFormat()->align([], $this->clock->now());

            return;
        }
        $this->discountTargets->productReplaced($source, $variant, $target, $to->variant);
        $this->products->remove($source);
    }
}
