<?php

declare(strict_types=1);

namespace App\Discount\Domain;

use App\Discount\Domain\Exception\NoDiscountCondition;
use App\Discount\Domain\Exception\NotAManualDiscount;

enum DiscountTrigger
{
    case Automatic;
    case Manual;

    public static function automatic(): self
    {
        return self::Automatic;
    }

    public static function manual(): self
    {
        return self::Manual;
    }

    public function isManual(): bool
    {
        return self::Manual === $this;
    }

    public function appliesAutomatically(): bool
    {
        return self::Automatic === $this;
    }

    /**
     * @param list<ConditionSpec> $specs
     *
     * @return list<ConditionSpec>
     */
    public function conditionsFrom(array $specs): array
    {
        return match ($this) {
            self::Manual => [],
            self::Automatic => [] === $specs ? throw new NoDiscountCondition() : $specs,
        };
    }

    public function assertManual(string $ruleName): void
    {
        if (!$this->isManual()) {
            throw new NotAManualDiscount($ruleName);
        }
    }
}
