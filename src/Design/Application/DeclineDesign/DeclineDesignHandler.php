<?php

declare(strict_types=1);

namespace App\Design\Application\DeclineDesign;

use App\Design\Domain\DesignRepository;
use App\Product\Domain\CategoryRepository;
use App\Shared\Application\Transaction;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class DeclineDesignHandler
{
    public function __construct(
        private DesignRepository $designs,
        private CategoryRepository $categories,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $designId, string $categoryId): Ulid
    {
        $rendition = $this->designs->get(Ulid::fromString($designId))->decline($this->categories->get(Ulid::fromString($categoryId)), $this->clock->now());
        $this->transaction->saveChanges();

        return $rendition->id();
    }
}
