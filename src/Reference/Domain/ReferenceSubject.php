<?php

declare(strict_types=1);

namespace App\Reference\Domain;

use App\Shared\Domain\BusinessTime;

final readonly class ReferenceSubject
{
    private function __construct(
        public \DateTimeImmutable $moment,
        public string $categoryCode,
        public string $nameCode,
    ) {
    }

    public static function at(\DateTimeImmutable $moment): self
    {
        return new self(BusinessTime::local($moment), '', '');
    }

    public static function named(\DateTimeImmutable $moment, string $categoryCode, string $nameCode): self
    {
        return new self(BusinessTime::local($moment), $categoryCode, $nameCode);
    }
}
