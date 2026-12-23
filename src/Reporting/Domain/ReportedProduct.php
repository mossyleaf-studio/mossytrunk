<?php

declare(strict_types=1);

namespace App\Reporting\Domain;

use App\Shared\Domain\Money;
use Symfony\Component\Uid\Ulid;

final readonly class ReportedProduct
{
    /**
     * @param list<ReportedStock> $stock
     */
    public function __construct(
        public Ulid $id,
        public string $name,
        public Ulid $categoryId,
        public string $categoryName,
        public Money $sellingPrice,
        public bool $isSupply,
        public bool $isArchived,
        public array $stock,
    ) {
    }
}
