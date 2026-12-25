<?php

declare(strict_types=1);

namespace App\Integration\Application\ImportSales;

use App\Integration\Application\ExternalSale;
use App\Shared\Domain\Exception\DomainException;

final readonly class RefusedSale
{
    public string $reference;

    public \DateTimeImmutable $placedAt;

    public function __construct(ExternalSale $sale, public DomainException $refusal)
    {
        $this->reference = $sale->reference;
        $this->placedAt = $sale->placedAt;
    }
}
