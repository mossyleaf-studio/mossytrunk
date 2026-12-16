<?php

declare(strict_types=1);

namespace App\Reporting\Application;

use Symfony\Component\Uid\Ulid;

interface ProductTypeNames
{
    /**
     * @param list<Ulid> $productIds
     *
     * @return array<string, string>
     */
    public function of(array $productIds): array;
}
