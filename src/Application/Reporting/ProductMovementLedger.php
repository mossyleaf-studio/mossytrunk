<?php

declare(strict_types=1);

namespace App\Application\Reporting;

use Symfony\Component\Uid\Ulid;

interface ProductMovementLedger
{
    /**
     * @param \Closure(string): string $labelOfSource
     *
     * @return list<ProductMovement>
     */
    public function sales(Ulid $productId, \Closure $labelOfSource): array;

    /**
     * @return list<ProductMovement>
     */
    public function supplies(Ulid $productId): array;

    /**
     * @return list<ProductMovement>
     */
    public function losses(Ulid $productId): array;
}
