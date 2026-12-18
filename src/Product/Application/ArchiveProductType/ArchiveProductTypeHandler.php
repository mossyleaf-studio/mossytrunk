<?php

declare(strict_types=1);

namespace App\Product\Application\ArchiveProductType;

use App\Product\Domain\ProductTypeRepository;
use App\Shared\Application\Transaction;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

final readonly class ArchiveProductTypeHandler
{
    public function __construct(
        private ProductTypeRepository $types,
        private ClockInterface $clock,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $typeId): void
    {
        $this->types->get(Ulid::fromString($typeId))->archive($this->clock->now());
        $this->transaction->saveChanges();
    }
}
