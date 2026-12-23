<?php

declare(strict_types=1);

namespace App\Product\Application\BatchUpdateProducts;

use App\Product\Domain\Product;
use App\Shared\Domain\BusinessTime;
use App\Shared\Domain\Money;

final readonly class SellingRepricing
{
    private function __construct(
        private ?\DateTimeImmutable $since,
        private \DateTimeImmutable $now,
    ) {
    }

    public static function since(?string $day, \DateTimeImmutable $now): self
    {
        $today = null === $day || BusinessTime::day($now) === $day;

        return new self($today ? null : BusinessTime::at($day), $now);
    }

    public function reprice(Product $product, Money $price, string $format): void
    {
        if (null === $this->since) {
            $product->prices()->reprice($price, $this->now, $format);
        } else {
            $product->prices()->record($price, $this->since, $this->now, $format);
        }
    }
}
