<?php

declare(strict_types=1);

namespace App\Product\Domain;

use App\Shared\Domain\Exception\NegativeAmount;
use App\Shared\Domain\Money;
use App\Shared\Domain\VariantLabel;

final readonly class UsualPrices
{
    /**
     * @param array<string, int> $prices cents by format, '' for a category without formats
     */
    private function __construct(private array $prices)
    {
    }

    /**
     * @param array<string, int> $prices
     */
    public static function of(array $prices): self
    {
        return new self($prices);
    }

    /**
     * @return array<string, int>
     */
    public function all(): array
    {
        return $this->prices;
    }

    public function on(string $format): ?Money
    {
        $price = array_find($this->prices, static fn (int $cents, int|string $name): bool => VariantLabel::same((string) $name, $format));

        return null === $price ? null : Money::cents($price);
    }

    /**
     * @param list<string> $formats
     */
    public function keeping(array $formats): self
    {
        $kept = [];
        foreach ($formats ?: [''] as $format) {
            $price = $this->on($format);
            if (null !== $price) {
                if ($price->isNegative()) {
                    throw new NegativeAmount('selling_price');
                }
                $kept[$format] = $price->amount();
            }
        }

        return new self($kept);
    }

    public function renamed(string $from, string $to): self
    {
        $renamed = [];
        foreach ($this->prices as $format => $cents) {
            $renamed[VariantLabel::same((string) $format, $from) ? $to : (string) $format] = $cents;
        }

        return new self($renamed);
    }
}
