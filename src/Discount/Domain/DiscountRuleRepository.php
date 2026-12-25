<?php

declare(strict_types=1);

namespace App\Discount\Domain;

use Symfony\Component\Uid\Ulid;

interface DiscountRuleRepository
{
    public function add(DiscountRule $rule): void;

    public function remove(DiscountRule $rule): void;

    public function get(Ulid $id): DiscountRule;

    public function count(): int;

    /**
     * @return list<DiscountRule>
     */
    public function all(): array;

    /**
     * @param list<Ulid> $ids products, types or collections the rules target
     *
     * @return list<DiscountRule>
     */
    public function targeting(array $ids): array;
}
