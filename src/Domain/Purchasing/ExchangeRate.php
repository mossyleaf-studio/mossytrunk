<?php

declare(strict_types=1);

namespace App\Domain\Purchasing;

use App\Domain\Purchasing\Exception\NonPositiveExchangeRate;
use App\Domain\Shared\Money;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final readonly class ExchangeRate
{
    public const int PAR = 1_000_000;

    private function __construct(
        #[ORM\Column(length: 3, enumType: Currency::class, options: ['default' => 'EUR'])]
        private Currency $currency,
        #[ORM\Column(options: ['default' => self::PAR])]
        private int $exchangeRateMicros,
    ) {
    }

    public static function euro(): self
    {
        return new self(Currency::Euro, self::PAR);
    }

    public static function of(Currency $currency, int $micros): self
    {
        if (Currency::Euro === $currency) {
            return self::euro();
        }
        if ($micros < 1) {
            throw new NonPositiveExchangeRate();
        }

        return new self($currency, $micros);
    }

    public function inEuros(Money $amount): Money
    {
        return $amount->prorate($this->exchangeRateMicros, self::PAR);
    }

    public function currency(): Currency
    {
        return $this->currency;
    }

    public function micros(): int
    {
        return $this->exchangeRateMicros;
    }

    public function rate(): float
    {
        return $this->exchangeRateMicros / self::PAR;
    }

    public function equals(self $other): bool
    {
        return $this->currency === $other->currency && $this->exchangeRateMicros === $other->exchangeRateMicros;
    }
}
