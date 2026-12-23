<?php

declare(strict_types=1);

namespace App\Discount\Application;

use App\Discount\Domain\DiscountRuleRepository;
use Symfony\Component\Uid\Ulid;

final readonly class FormatRemovedFromDiscounts
{
    public function __construct(private DiscountRuleRepository $rules)
    {
    }

    public function __invoke(Ulid $formatId, string $formatName): void
    {
        foreach ($this->rules->targeting([$formatId]) as $rule) {
            $rule->withdrawFormat($formatId, $formatName);
        }
    }
}
