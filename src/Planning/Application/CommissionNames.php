<?php

declare(strict_types=1);

namespace App\Planning\Application;

use Symfony\Component\Uid\Ulid;

interface CommissionNames
{
    /**
     * @param list<Ulid> $ids
     *
     * @return array<string, array{title: string, customer: string}> the commissions of the workspace, by id
     */
    public function of(array $ids): array;
}
