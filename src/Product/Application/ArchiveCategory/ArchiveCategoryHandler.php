<?php

declare(strict_types=1);

namespace App\Product\Application\ArchiveCategory;

use App\Product\Domain\CategoryRepository;
use App\Shared\Application\Transaction;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class ArchiveCategoryHandler
{
    public function __construct(
        private CategoryRepository $categories,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $categoryId): void
    {
        $this->categories->get(Ulid::fromString($categoryId))->archive($this->clock->now());
        $this->transaction->saveChanges();
    }
}
