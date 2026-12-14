<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Shared\Money;
use Symfony\Component\Uid\Ulid;

final readonly class ReportedProduct
{
    /**
     * @param list<ReportedStock> $stock
     */
    public function __construct(
        public Ulid $id,
        public string $name,
        public Ulid $typeId,
        public string $typeName,
        public Money $sellingPrice,
        public bool $isSupply,
        public bool $isArchived,
        public array $stock,
    ) {
    }
}
